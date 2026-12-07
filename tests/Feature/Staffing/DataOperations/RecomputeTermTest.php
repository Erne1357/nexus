<?php

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Scheduling\Actions\SyncScheduleConflicts;
use App\Modules\Staffing\DataOperations\RecomputeTerm;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\StaffingRanking;
use App\Modules\Staffing\Models\TeacherTermLoad;
use Illuminate\Support\Facades\Cache;
use Tests\Support\Staffing\SelectionWorld;

/*
| `staffing.recompute_term` (paquetes de datos, ADR-0041): que la carga por docente, el ranking docente y los choques del
| periodo estén al día. Si el recálculo no cambia nada, dice «sin cambios». Datos ficticios.
*/

beforeEach(function () {
    $this->world = SelectionWorld::create(SelectionStatus::Draft);
    $this->teacher = $this->world->teacher();
    $this->world->group('A')->update(['teacher_id' => $this->teacher->id]);
    $this->world->group('B', [[2, '09:00', '10:00']])->update(['teacher_id' => $this->teacher->id]);
});

function recomputeTermApply(?string $term = null): OperationOutcome
{
    return app(RecomputeTerm::class)->prepare(['periodo' => $term ?? test()->world->term->code])->apply(test()->world->admin);
}

it('recalcula la carga por docente, el ranking y los choques del periodo', function () {
    $outcome = recomputeTermApply();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toStartWith("Recalcula {$this->world->term->code}: carga de")
        ->and(TeacherTermLoad::query()->where('term_id', $this->world->term->id)->where('teacher_id', $this->teacher->id)->exists())->toBeTrue()
        ->and(StaffingRanking::query()->where('term_id', $this->world->term->id)->exists())->toBeTrue()
        ->and(Cache::has(SyncScheduleConflicts::stampKey($this->world->term->id, $this->world->selection->modality_id)))->toBeTrue();
});

it('si ya estaba al día dice «sin cambios»', function () {
    recomputeTermApply();

    $outcome = recomputeTermApply();

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toStartWith("{$this->world->term->code} ya estaba al día");
});

it('un periodo que no existe falla al resolver', function () {
    expect(fn () => recomputeTermApply('19991'))->toThrow(InvalidDataPackage::class, 'no existe el periodo 19991');
});
