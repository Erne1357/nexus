<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherHourAllowance;
use App\Modules\Staffing\Actions\RecordPriorChoice;
use App\Modules\Staffing\Actions\Selection\PublishSelection;
use App\Modules\Staffing\Actions\Selection\ResetSelectionToDraft;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Jobs\InviteSelectionTeachersJob;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\PriorChoiceHoursPending;
use App\Modules\Staffing\Notifications\SelectionFinishedWithPending;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Notifications\SelectionTurnStarting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| Regresar una orden de selección a borrador (corrección de datos, paquetes de datos de la ADR-0042): la selección vuelve
| a `draft` con la ventana por omisión, conserva los renglones del CSV sin lo del turno ni el cierre, borra los agregados
| (o todos, con la cola vacía), quita las horas que la selección autorizó y las campanas que mandó, y no toca cargas,
| grupos ni asignaciones. Nombres ficticios.
*/

/**
 * Una campana guardada como la deja el canal `database`.
 *
 * @param  array<string, mixed>  $data
 */
function resetSelectionBell(User $user, string $type, string $termId, string $modalityId, CarbonImmutable $at, array $data = []): string
{
    $id = (string) Str::uuid7();

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => $type,
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => json_encode(['title' => 'Aviso', 'term_id' => $termId, 'modality_id' => $modalityId, ...$data]),
        'created_at' => $at,
        'updated_at' => $at,
    ]);

    return $id;
}

function resetSelectionAllowance(Teacher $teacher, Term $term, CarbonImmutable $at): TeacherHourAllowance
{
    return TeacherHourAllowance::query()->create([
        'teacher_id' => $teacher->id, 'term_id' => $term->id, 'hours' => 24, 'reason' => 'Cerró su carga (SEL-05).', 'granted_by' => null, 'granted_at' => $at,
    ]);
}

/**
 * Una selección en la ronda extra, publicada hace dos días, con un renglón del CSV ya cerrado y uno agregado.
 *
 * @return array{world: SelectionWorld, csv: Teacher, appended: Teacher, publishedAt: CarbonImmutable}
 */
function resetSelectionWorld(): array
{
    $world = SelectionWorld::create(SelectionStatus::ExtraRound);
    $publishedAt = CarbonImmutable::now()->subDays(2)->startOfSecond();
    $world->selection->update([
        'starts_at' => $publishedAt->addDay(), 'published_at' => $publishedAt, 'first_round_ends_at' => $publishedAt->addDay()->addHour(),
        'extra_round_starts_at' => $publishedAt->addDays(2), 'extra_round_ends_at' => $publishedAt->addDays(3),
        'window_starts' => '08:00', 'window_ends' => '18:00', 'weekdays' => [1, 3], 'slot_minutes' => 15,
    ]);
    $csv = $world->teacher(name: 'Docente Del Csv', entry: [
        'source' => SelectionEntrySource::Csv, 'csv_name' => 'Docente Del Csv', 'tier' => 1, 'failed_criteria' => 1,
        'status' => SelectionEntryStatus::PendingExtra, 'closed_at' => now(), 'closed_hours' => 12,
        'extra_slot_starts_at' => now(), 'extra_slot_ends_at' => now()->addMinutes(30), 'out_of_band_acknowledged_at' => now(),
        'notified_soon_at' => now(), 'notified_start_at' => now(), 'notified_extra_at' => now(),
    ]);
    $appended = $world->teacher(position: 2, name: 'Docente Agregado', entry: ['source' => SelectionEntrySource::Appended]);

    return ['world' => $world, 'csv' => $csv, 'appended' => $appended, 'publishedAt' => $publishedAt];
}

it('desde la ronda extra deja el borrador con la ventana por omisión y la cola del CSV sin turnos ni cierres', function () {
    ['world' => $world, 'csv' => $csv] = resetSelectionWorld();
    $group = $world->group('A');
    $group->update(['teacher_id' => $csv->id]);

    $counts = app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);

    $selection = $world->selection->fresh();
    expect($selection)
        ->status->toBe(SelectionStatus::Draft)
        ->starts_at->toBeNull()
        ->published_at->toBeNull()
        ->first_round_ends_at->toBeNull()
        ->extra_round_starts_at->toBeNull()
        ->extra_round_ends_at->toBeNull()
        ->finished_at->toBeNull()
        ->cancelled_at->toBeNull()
        ->weekdays->toBe([1, 2, 3, 4, 5])
        ->slot_minutes->toBe(30)
        ->and(substr((string) $selection->window_starts, 0, 5))->toBe('09:00')
        ->and(substr((string) $selection->window_ends, 0, 5))->toBe('14:00');

    $entries = SelectionEntry::query()->where('selection_id', $selection->id)->get();
    expect($entries)->toHaveCount(1)
        ->and($entries->sole())
        ->teacher_id->toBe($csv->id)
        ->source->toBe(SelectionEntrySource::Csv)
        ->csv_name->toBe('Docente Del Csv')
        ->tier->toBe(1)
        ->failed_criteria->toBe(1)
        ->status->toBe(SelectionEntryStatus::Waiting)
        ->position->toBe(0)
        ->slot_index->toBe(0)
        ->slot_starts_at->toBeNull()
        ->slot_ends_at->toBeNull()
        ->extra_slot_starts_at->toBeNull()
        ->extra_slot_ends_at->toBeNull()
        ->closed_at->toBeNull()
        ->closed_hours->toBeNull()
        ->out_of_band_acknowledged_at->toBeNull()
        ->prior_choice_at->toBeNull()
        ->notified_soon_at->toBeNull()
        ->notified_start_at->toBeNull()
        ->notified_extra_at->toBeNull();

    expect($counts['entries'])->toBe(1)
        ->and($group->fresh()->teacher_id)->toBe($csv->id)
        ->and($world->load->fresh()->status)->toBe($world->load->status)
        ->and($selection->loads()->pluck('academic_loads.id')->all())->toBe([$world->load->id]);
});

it('quita las horas que autorizó la selección y las campanas que mandó, y deja lo demás', function () {
    ['world' => $world, 'csv' => $csv, 'appended' => $appended, 'publishedAt' => $publishedAt] = resetSelectionWorld();
    resetSelectionAllowance($csv, $world->term, $publishedAt->addHours(5));
    resetSelectionAllowance($appended, $world->term, $publishedAt->addHours(6));
    $before = resetSelectionAllowance(Teacher::factory()->create(), $world->term, $publishedAt->subDay());
    $otherTerm = resetSelectionAllowance($csv, Term::factory()->create(), $publishedAt->addHours(5));
    $modality = $world->selection->modality_id;
    resetSelectionBell($csv->user, SelectionTurnPublished::class, $world->term->id, $modality, $publishedAt->addMinute());
    resetSelectionBell($appended->user, PriorChoiceHoursPending::class, $world->term->id, $modality, $publishedAt->addMinute());
    resetSelectionBell($world->admin, SelectionFinishedWithPending::class, $world->term->id, $modality, $publishedAt->addDays(3), ['parameters' => ['seleccion' => $world->selection->id]]);
    $older = resetSelectionBell($csv->user, SelectionTurnPublished::class, $world->term->id, $modality, $publishedAt->subDay());
    $otherModality = resetSelectionBell($csv->user, SelectionTurnPublished::class, $world->term->id, modalityOf('EAD')->id, $publishedAt->addMinute());
    $otherKind = resetSelectionBell($csv->user, 'App\\Modules\\Core\\Notifications\\SomethingElse', $world->term->id, $modality, $publishedAt->addMinute());

    $counts = app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);

    expect(TeacherHourAllowance::query()->pluck('id')->sort()->values()->all())->toBe(collect([$before->id, $otherTerm->id])->sort()->values()->all())
        ->and(DB::table('notifications')->pluck('id')->sort()->values()->all())->toBe(collect([$older, $otherModality, $otherKind])->sort()->values()->all())
        ->and($counts)->toBe(['entries' => 1, 'allowances' => 2, 'kept_allowances' => 0, 'notifications' => 3]);

    $entry = Activity::query()->where('event', 'selection_reset_to_draft')->sole();
    expect($entry->causer_id)->toBe($world->admin->id)
        ->and($entry->subject_id)->toBe($world->selection->id)
        ->and($entry->properties->all())->toMatchArray(['from' => 'extra_round', 'entries' => 1, 'allowances' => 2, 'kept_allowances' => 0, 'notifications' => 3])
        ->and(Activity::query()->where('event', 'hour_allowance_revoked')->count())->toBe(2);
});

it('borra las campanas que llevan el id de la selección y deja las de otra selección', function () {
    ['world' => $world, 'csv' => $csv, 'publishedAt' => $publishedAt] = resetSelectionWorld();
    $modality = $world->selection->modality_id;
    $other = (string) Str::uuid7();
    resetSelectionBell($csv->user, SelectionTurnStarting::class, $world->term->id, $modality, $publishedAt->addHour(), ['selection_id' => $world->selection->id]);
    resetSelectionBell($world->admin, SelectionFinishedWithPending::class, $world->term->id, $modality, $publishedAt->addDay(), ['selection_id' => $world->selection->id]);
    $theirs = resetSelectionBell($csv->user, SelectionTurnStarting::class, $world->term->id, $modality, $publishedAt->addHour(), ['selection_id' => $other]);

    $counts = app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);

    expect($counts['notifications'])->toBe(2)
        ->and(DB::table('notifications')->pluck('id')->all())->toBe([$theirs]);
});

it('un docente que está en la cola de otra selección del periodo conserva sus horas y sus campanas de esa otra', function () {
    ['world' => $world, 'csv' => $csv, 'appended' => $appended, 'publishedAt' => $publishedAt] = resetSelectionWorld();
    $other = Selection::factory()->create([
        'term_id' => $world->term->id, 'modality_id' => modalityOf('EAD')->id, 'department_id' => Department::factory()->create()->id,
        'status' => SelectionStatus::Running, 'published_at' => $publishedAt,
    ]);
    SelectionEntry::factory()->for($other)->create(['teacher_id' => $csv->id]);
    $shared = resetSelectionAllowance($csv, $world->term, $publishedAt->addHours(5));
    resetSelectionAllowance($appended, $world->term, $publishedAt->addHours(5));
    $ours = resetSelectionBell($csv->user, SelectionTurnPublished::class, $world->term->id, $world->selection->modality_id, $publishedAt->addMinute(), ['selection_id' => $world->selection->id]);
    $theirs = resetSelectionBell($csv->user, SelectionTurnPublished::class, $world->term->id, $other->modality_id, $publishedAt->addMinute(), ['selection_id' => $other->id]);
    $oldShared = resetSelectionBell($csv->user, SelectionTurnPublished::class, $world->term->id, $world->selection->modality_id, $publishedAt->addMinute());
    resetSelectionBell($appended->user, SelectionTurnPublished::class, $world->term->id, $world->selection->modality_id, $publishedAt->addMinute());

    $counts = app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);

    expect($counts)->toBe(['entries' => 1, 'allowances' => 1, 'kept_allowances' => 1, 'notifications' => 2])
        ->and(TeacherHourAllowance::query()->pluck('id')->all())->toBe([$shared->id])
        ->and(DB::table('notifications')->pluck('id')->sort()->values()->all())->toBe(collect([$theirs, $oldShared])->sort()->values()->all())
        ->and(DB::table('notifications')->where('id', $ours)->exists())->toBeFalse();
});

it('las horas de la elección previa que autoriza la publicación caen dentro de ella aunque el reloj avance, y se quitan', function () {
    Notification::fake();
    Bus::fake([InviteSelectionTeachersJob::class]);
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $world->selection->update(['starts_at' => null]);
    $prior = $world->teacher(name: 'Docente Previo');
    app(RecordPriorChoice::class)->handle($world->term, $world->selection->modality, $prior, [['group' => $world->group('A')]], $world->admin);
    // Cada autorización tarda: el reloj avanza dos segundos al guardarla.
    TeacherHourAllowance::saved(fn () => $this->travel(2)->seconds());

    app(PublishSelection::class)->handle($world->selection->fresh(), $world->admin);

    $allowance = TeacherHourAllowance::query()->where('teacher_id', $prior->id)->sole();
    expect($allowance->granted_at->greaterThanOrEqualTo($world->selection->fresh()->published_at))->toBeTrue();

    expect(app(ResetSelectionToDraft::class)->handle($world->selection->fresh(), $world->admin)['allowances'])->toBe(1)
        ->and(TeacherHourAllowance::query()->exists())->toBeFalse();
});

it('la campana del turno que manda la publicación lleva el id de la selección y se va al regresar a borrador', function () {
    Bus::fake([InviteSelectionTeachersJob::class]);
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $world->selection->update(['starts_at' => CarbonImmutable::now()->addDays(3)->setTime(9, 0), 'window_starts' => '09:00', 'window_ends' => '15:00', 'weekdays' => [1, 2, 3, 4, 5], 'slot_minutes' => 30]);
    $teacher = $world->teacher(name: 'Docente Con Turno');
    $world->group('A');

    app(PublishSelection::class)->handle($world->selection->fresh(), $world->admin);

    $bell = DB::table('notifications')->where('type', SelectionTurnPublished::class)->where('notifiable_id', $teacher->user_id)->sole();
    expect(json_decode($bell->data, true)['selection_id'])->toBe($world->selection->id)
        ->and(app(ResetSelectionToDraft::class)->handle($world->selection->fresh(), $world->admin)['notifications'])->toBe(1)
        ->and(DB::table('notifications')->where('id', $bell->id)->exists())->toBeFalse();
});

it('con la cola vacía un borrador también pierde sus renglones y deja bitácora', function () {
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $world->teacher();
    $world->teacher(position: 2, name: 'Docente Dos');

    $counts = app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin, emptyQueue: true);

    expect($counts['entries'])->toBe(2)
        ->and(SelectionEntry::query()->where('selection_id', $world->selection->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'selection_reset_to_draft')->sole()->properties['from'])->toBe('draft');
});

it('las campanas de la selección de otro departamento se quedan', function () {
    ['world' => $world, 'publishedAt' => $publishedAt] = resetSelectionWorld();
    $other = Selection::factory()->create([
        'term_id' => $world->term->id, 'modality_id' => $world->selection->modality_id, 'department_id' => Department::factory()->create()->id,
        'status' => SelectionStatus::Running, 'published_at' => $publishedAt,
    ]);
    $outsider = Teacher::factory()->create(['user_id' => User::factory()->create()->id]);
    SelectionEntry::factory()->for($other)->create(['teacher_id' => $outsider->id]);
    $theirs = resetSelectionBell($outsider->user, SelectionTurnPublished::class, $world->term->id, $world->selection->modality_id, $publishedAt->addMinute());
    $theirPending = resetSelectionBell($world->admin, SelectionFinishedWithPending::class, $world->term->id, $world->selection->modality_id, $publishedAt->addDay(), ['parameters' => ['seleccion' => $other->id]]);

    app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);

    expect(DB::table('notifications')->pluck('id')->sort()->values()->all())->toBe(collect([$theirs, $theirPending])->sort()->values()->all())
        ->and($other->fresh()->status)->toBe(SelectionStatus::Running);
});

it('con la cola vacía borra todos los renglones', function () {
    ['world' => $world] = resetSelectionWorld();

    $counts = app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin, emptyQueue: true);

    expect(SelectionEntry::query()->where('selection_id', $world->selection->id)->exists())->toBeFalse()
        ->and($counts['entries'])->toBe(2)
        ->and($world->selection->fresh()->status)->toBe(SelectionStatus::Draft);
});

it('un borrador no cambia y no deja bitácora', function () {
    $world = SelectionWorld::create(SelectionStatus::Draft);
    $teacher = $world->teacher(entry: ['source' => SelectionEntrySource::Appended]);

    $counts = app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);

    expect($counts)->toBe(['entries' => 0, 'allowances' => 0, 'kept_allowances' => 0, 'notifications' => 0])
        ->and($world->entryOf($teacher)->exists)->toBeTrue()
        ->and(Activity::query()->where('event', 'selection_reset_to_draft')->exists())->toBeFalse();
});

it('una selección cancelada no vuelve a borrador', function () {
    $world = SelectionWorld::create(SelectionStatus::Cancelled);

    expect(fn () => app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin))
        ->toThrow(ValidationException::class, 'cancelada');

    expect($world->selection->fresh()->status)->toBe(SelectionStatus::Cancelled);
});

it('regresa a borrador desde publicada, en curso y terminada', function (SelectionStatus $status) {
    $world = SelectionWorld::create($status);
    $world->selection->update(['published_at' => now()->subDay()]);

    app(ResetSelectionToDraft::class)->handle($world->selection, $world->admin);

    expect($world->selection->fresh()->status)->toBe(SelectionStatus::Draft);
})->with([SelectionStatus::Published, SelectionStatus::Running, SelectionStatus::Finished]);
