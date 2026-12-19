<?php

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Staffing\DataOperations\SelectionDraft;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\SelectionEntry;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| `staffing.selection_draft` (paquetes de datos, ADR-0042): que la orden de selección de un departamento esté en
| borrador (ResetSelectionToDraft). Avisa cuántos grupos siguen con el docente que los tomó en su turno. Datos ficticios.
*/

beforeEach(function () {
    $this->world = SelectionWorld::create(SelectionStatus::Running);
    $this->world->selection->update(['published_at' => now()->subDay()]);
    $this->world->department->update(['code' => '990000']);
});

function selectionDraftApply(array $fields = []): OperationOutcome
{
    return app(SelectionDraft::class)->prepare([
        'periodo' => test()->world->term->code, 'modalidad' => 'PRES', 'departamento' => '990000', ...$fields,
    ])->apply(test()->world->admin);
}

it('regresa la selección a borrador y dice qué quitó', function () {
    $this->world->teacher();

    $outcome = selectionDraftApply();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe("La selección de 990000 {$this->world->term->code} PRES pasa de En curso a borrador: quita 0 renglones, 0 autorizaciones de horas y 0 avisos")
        ->and($this->world->selection->fresh()->status)->toBe(SelectionStatus::Draft)
        ->and(Activity::query()->where('event', 'selection_reset_to_draft')->sole()->causer_id)->toBe($this->world->admin->id);
});

it('con vaciar_cola borra todos los renglones', function () {
    $this->world->teacher();

    selectionDraftApply(['vaciar_cola' => true]);

    expect(SelectionEntry::query()->where('selection_id', $this->world->selection->id)->exists())->toBeFalse();
});

it('con vaciar_cola en un borrador con renglones los borra y dice que cambió', function () {
    selectionDraftApply();
    $this->world->teacher();

    $outcome = selectionDraftApply(['vaciar_cola' => true]);
    $again = selectionDraftApply(['vaciar_cola' => true]);

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toContain('vacía su cola (1 renglones)')
        ->and(SelectionEntry::query()->where('selection_id', $this->world->selection->id)->exists())->toBeFalse()
        ->and($again->changed)->toBeFalse();
});

it('repetirla no cambia nada', function () {
    selectionDraftApply();
    $activities = Activity::query()->count();

    $outcome = selectionDraftApply();

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toContain('ya está en borrador')
        ->and(Activity::query()->count())->toBe($activities);
});

it('avisa cuántos grupos siguen con el docente que los tomó en su turno', function () {
    $teacher = $this->world->teacher();
    $group = $this->world->group('A');
    $group->update(['teacher_id' => $teacher->id]);
    GroupTeacherAssignment::query()->create([
        'term_id' => $group->term_id, 'modality_id' => $group->modality_id, 'group_id' => $group->id, 'teacher_id' => $teacher->id,
        'assigned_by' => $this->world->admin->id, 'assigned_at' => now(), 'reason' => 'Orden de selección, turno 1',
    ]);

    $outcome = selectionDraftApply();

    expect($outcome->line)->toEndWith('; 1 grupos siguen con el docente que los tomó en su turno')
        ->and($group->fresh()->teacher_id)->toBe($teacher->id);
});

it('una clave que no existe falla al resolver', function (array $fields, string $message) {
    expect(fn () => selectionDraftApply($fields))->toThrow(InvalidDataPackage::class, $message);
})->with([
    'periodo' => [['periodo' => '19991'], 'no existe el periodo 19991'],
    'departamento' => [['departamento' => '000000'], 'no existe el departamento 000000'],
    'modalidad' => [['modalidad' => 'NADA'], 'no existe la modalidad NADA'],
]);

it('una selección cancelada no se encuentra', function () {
    $this->world->selection->update(['status' => SelectionStatus::Cancelled]);

    expect(fn () => selectionDraftApply())->toThrow(InvalidDataPackage::class, 'no hay una orden de selección sin cancelar de 990000');
});
