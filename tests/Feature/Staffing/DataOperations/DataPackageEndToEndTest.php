<?php

use App\Modules\Core\Actions\DataPackages\ApplyDataPackage;
use App\Modules\Core\Models\DataPackageRun;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\PriorChoice;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| Un paquete de datos con los cinco tipos del juego inicial (ADR-0042), como el que revirtió una prueba de la orden de
| selección: la selección vuelve a borrador, se suelta un grupo tomado en el turno, un docente queda con su elección
| previa, un grupo vuelve a su salón y se recalcula el periodo. Se ensaya, se aplica y se repite: la segunda corrida da
| «sin cambios» en todo y solo deja la corrida en la bitácora. RFC, claves y nombres ficticios.
*/

beforeEach(function () {
    Notification::fake();
    $this->world = SelectionWorld::create(SelectionStatus::Running);
    $this->world->selection->update(['published_at' => now()->subDay()]);
    $this->world->department->update(['code' => '990000']);

    $this->taker = $this->world->teacher(name: 'Docente Del Turno');
    $this->taker->update(['rfc' => 'XAXX010101000']);
    $this->prior = $this->world->teacher(position: 2, name: 'Docente Previo');
    $this->prior->update(['rfc' => 'XBXX010101000']);

    $this->taken = $this->world->group('C');
    $this->taken->update(['teacher_id' => $this->taker->id]);
    GroupTeacherAssignment::query()->create([
        'term_id' => $this->taken->term_id, 'modality_id' => $this->taken->modality_id, 'group_id' => $this->taken->id, 'teacher_id' => $this->taker->id,
        'assigned_by' => $this->world->admin->id, 'assigned_at' => now(), 'reason' => 'Orden de selección, turno 1',
    ]);
    $this->priorGroup = $this->world->group('D', [[2, '11:00', '12:00']]);
    $this->roomGroup = $this->world->group('F', [[3, '09:00', '10:00']]);
    $this->room = $this->world->room('101', confirm: false);

    $term = $this->world->term->code;
    $yaml = <<<YAML
        motivo: Revertir una prueba de la orden de selección
        operaciones:
          - tipo: staffing.selection_draft
            periodo: "{$term}"
            modalidad: PRES
            departamento: "990000"
          - tipo: staffing.group_teacher
            periodo: "{$term}"
            grupo: {materia: {$this->taken->subject->code}, codigo: C}
            docente: null
            motivo: Reversión de la prueba
          - tipo: staffing.prior_choice
            periodo: "{$term}"
            modalidad: PRES
            docente: XBXX010101000
            estado: presente
            grupos:
              - {materia: {$this->priorGroup->subject->code}, codigo: D}
          - tipo: scheduling.group_room
            periodo: "{$term}"
            grupo: {materia: {$this->roomGroup->subject->code}, codigo: F}
            salon: "101"
          - tipo: staffing.recompute_term
            periodo: "{$term}"
        YAML;

    $this->path = sys_get_temp_dir().'/nexus-paquete-e2e-'.bin2hex(random_bytes(6)).'.yaml';
    file_put_contents($this->path, $yaml);
});

afterEach(fn () => @unlink($this->path));

it('el simulacro dice qué cambiaría sin guardar nada', function () {
    $result = app(ApplyDataPackage::class)->handle($this->path, $this->world->admin, dryRun: true);

    expect(array_map(fn ($outcome): bool => $outcome->changed, $result->outcomes))->toBe([true, true, true, true, true])
        ->and($result->outcomes[0]->line)->toEndWith('; 1 grupos siguen con el docente que los tomó en su turno')
        ->and($this->world->selection->fresh()->status)->toBe(SelectionStatus::Running)
        ->and($this->taken->fresh()->teacher_id)->toBe($this->taker->id)
        ->and(PriorChoice::query()->exists())->toBeFalse()
        ->and($this->roomGroup->sessions()->whereNotNull('room_id')->exists())->toBeFalse();
});

it('aplica los cinco tipos y la segunda corrida da «sin cambios» en todo', function () {
    $first = app(ApplyDataPackage::class)->handle($this->path, $this->world->admin, dryRun: false);

    expect(array_map(fn ($outcome): bool => $outcome->changed, $first->outcomes))->toBe([true, true, true, true, true])
        ->and($this->world->selection->fresh()->status)->toBe(SelectionStatus::Draft)
        ->and($this->taken->fresh()->teacher_id)->toBeNull()
        ->and(PriorChoice::query()->where('teacher_id', $this->prior->id)->exists())->toBeTrue()
        ->and($this->priorGroup->fresh()->teacher_id)->toBe($this->prior->id)
        ->and($this->roomGroup->sessions()->pluck('room_id')->unique()->all())->toBe([$this->room->id]);

    $activities = Activity::query()->count();

    $second = app(ApplyDataPackage::class)->handle($this->path, $this->world->admin, dryRun: false);

    expect(array_map(fn ($outcome): bool => $outcome->changed, $second->outcomes))->toBe([false, false, false, false, false])
        ->and(Activity::query()->count())->toBe($activities + 1)
        ->and(DataPackageRun::query()->where('dry_run', false)->count())->toBe(2);
});
