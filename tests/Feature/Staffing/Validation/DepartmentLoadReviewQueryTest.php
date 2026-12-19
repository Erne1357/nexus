<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\ScheduleConflict;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Queries\DepartmentLoadReviewQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Staffing\AssignmentWorld;

/*
| DepartmentLoadReviewQuery (tarea 1.94, VC-02, VC-03): la carga de un departamento con marcas y observaciones.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->modality = modalityOf('PRES');
    $this->isc = $this->world->career('ISC');
    $this->itic = $this->world->career('ITIC');
    $this->cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->redes = $this->world->subject('SCC-1020', 'Redes');
    $this->calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $this->cea);
    $this->query = fn () => app(DepartmentLoadReviewQuery::class);
    $this->board = fn (?Department $department = null) => ($this->query)()->board($this->world->term->id, $this->modality->id, ($department ?? $this->world->department)->id);
    $this->reviewer = User::factory()->create();
    $this->mark = fn ($group) => LoadGroupReview::factory()->create(['group_id' => $group->id, 'reviewed_by' => $this->reviewer->id]);
    $this->observe = fn ($subject, array $attributes = []) => LoadObservation::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => $this->modality->id,
        'career_id' => $this->isc->id,
        'department_id' => $this->world->department->id,
        'subject_id' => $subject->id,
        ...$attributes,
    ]);
});

it('VC-03: cuenta revisados sobre los grupos no cancelados; la marca de un grupo cancelado no cuenta', function () {
    $a = $this->world->group($this->poo, $this->isc, 'A', 3);
    $b = $this->world->group($this->poo, $this->isc, 'B', 3);
    $cancelled = $this->world->group($this->poo, $this->isc, 'C', 3, [], ['status' => GroupStatus::Cancelled]);
    ($this->mark)($a);
    ($this->mark)($cancelled);

    $board = ($this->board)();

    expect($board->total())->toBe(2)
        ->and($board->reviewed())->toBe(1)
        ->and(array_keys($board->marks))->toBe([$a->id])
        ->and($board->marks[$a->id]->reviewer->id)->toBe($this->reviewer->id)
        ->and($board->segmentCounts())->toBe(['por-revisar' => 1, 'revisados' => 1, 'con-observacion' => 0, 'todos' => 2])
        ->and($board->pendingIds('todos', 'todos', '', ''))->toBe([$b->id]);
});

it('VC-03: los segmentos y los filtros rápidos combinan como en Carga actual', function () {
    $teacher = $this->world->teacher('Ana Pérez');
    $reviewed = $this->world->group($this->poo, $this->isc, 'A', 3, [[1, '10:00', '11:00']], ['teacher_id' => $teacher->id]);
    $open = $this->world->group($this->poo, $this->isc, 'B', 3, [[2, '10:00', '11:00']]);
    $other = $this->world->group($this->redes, $this->itic, 'X', 5, [[3, '10:00', '11:00']]);
    ($this->mark)($reviewed);
    ($this->observe)($this->redes);

    $board = ($this->board)();
    $codes = fn (array $rows) => array_map(fn ($row) => $row['row']->group->code, $rows);

    expect($codes($board->rows('todos', 'todos', '', '')))->toBe(['A', 'B', 'X'])
        ->and($codes($board->rows('por-revisar', 'todos', '', '')))->toBe(['B', 'X'])
        ->and($codes($board->rows('revisados', 'todos', '', '')))->toBe(['A'])
        ->and($codes($board->rows('con-observacion', 'todos', '', '')))->toBe(['X'])
        ->and($codes($board->rows('por-revisar', 'sin_docente', '', '')))->toBe(['B', 'X'])
        ->and($codes($board->rows('todos', 'sin_docente', 'ITIC', '')))->toBe(['X'])
        ->and($codes($board->rows('por-revisar', 'todos', '', 'redes')))->toBe(['X'])
        ->and($board->pendingIds('por-revisar', 'todos', 'ITIC', ''))->toBe([$other->id])
        ->and($board->segmentCounts())->toBe(['por-revisar' => 2, 'revisados' => 1, 'con-observacion' => 1, 'todos' => 3])
        ->and($open->id)->not->toBeNull();
});

it('VC-03: «Para revisar» dice sin salón, sin docente, el choque con su regla y espacio sin marcar', function () {
    $this->poo->update(['required_space' => null]);
    $group = $this->world->group($this->poo, $this->isc, 'D', 3, [[1, '10:00', '11:00']]);
    $empty = $this->world->group($this->poo, $this->isc, 'E', 3, []);
    ScheduleConflict::factory()->forGroup($group)->create(['rule' => 'HC-01', 'message' => 'Ana Pérez ya da Redes, grupo D.']);

    $rows = collect(($this->board)()->rows('todos', 'todos', '', ''));
    $labels = fn (string $code) => $rows->first(fn ($row) => $row['row']->group->code === $code)['checks'];

    expect(collect($labels('D'))->pluck('label')->all())->toContain('Sin salón', 'Sin docente', 'HC-01 · Ana Pérez ya da Redes, grupo D.', 'Espacio sin marcar')
        ->and(collect($labels('D'))->firstWhere('label', 'HC-01 · Ana Pérez ya da Redes, grupo D.')['tone'])->toBe('error')
        ->and(collect($labels('D'))->firstWhere('label', 'Sin salón')['tone'])->toBe('warning')
        ->and(collect($labels('E'))->pluck('label')->all())->toContain('Sin horario');
});

it('VC-02: solo ve las observaciones de su departamento', function () {
    $this->world->group($this->poo, $this->isc, 'D', 3);
    $this->world->group($this->calculo, $this->isc, 'A', 1, [], ['department_id' => $this->cea->id]);
    $own = ($this->observe)($this->poo);
    ($this->observe)($this->calculo, ['department_id' => $this->cea->id]);
    ($this->observe)($this->poo, ['withdrawn_at' => now(), 'withdrawn_by' => $this->reviewer->id]);
    $resolved = ($this->observe)($this->poo, ['resolved_at' => now(), 'resolved_by' => $this->reviewer->id]);

    $sc = ($this->board)();
    $cea = ($this->board)($this->cea);

    expect(collect($sc->observations)->pluck('id')->sort()->values()->all())->toBe(collect([$own->id, $resolved->id])->sort()->values()->all())
        ->and($sc->pendingObservations())->toBe(1)
        ->and($sc->observations[0]->career->code)->toBe('ISC')
        ->and($cea->observations)->toHaveCount(1)
        ->and($cea->observations[0]->subject_id)->toBe($this->calculo->id);
});

it('VC-01: trae la validación vigente de cada carrera con grupos aquí y la del departamento', function () {
    $this->world->group($this->poo, $this->isc, 'D', 3);
    $this->world->group($this->poo, $this->itic, 'X', 3);
    $this->world->group($this->calculo, $this->isc, 'A', 1, [], ['department_id' => $this->cea->id]);
    $base = ['term_id' => $this->world->term->id, 'modality_id' => $this->modality->id];
    LoadValidation::factory()->forCareer($this->isc)->create([...$base, 'validated_at' => now()->subDay()]);
    $latest = LoadValidation::factory()->forCareer($this->isc)->create([...$base, 'validated_at' => now()]);
    $department = LoadValidation::factory()->forDepartment($this->world->department)->create($base);

    $board = ($this->board)();

    expect(array_keys($board->careerValidations))->toBe(['ISC'])
        ->and($board->careerValidations['ISC']->id)->toBe($latest->id)
        ->and($board->validation->id)->toBe($department->id)
        ->and(($this->board)($this->cea)->validation)->toBeNull();
});

it('VC-03: departmentsFor da solo los departamentos que el jefe puede validar', function () {
    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cea->id])->create();
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id])->create();
    $coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
    $codes = fn (User $user) => ($this->query)()->departmentsFor(app(Actor::class)->forUser($user), $this->modality->id)->pluck('code')->all();

    expect($codes($jefe))->toBe(['CEA'])
        ->and($codes($jpd))->toBe([$this->world->department->code])
        ->and($codes($coordinator))->toBe([]);
});

it('VC-03: usa un número fijo de consultas sin importar los grupos', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->board)();

        return count(DB::getQueryLog());
    };
    $first = $this->world->group($this->poo, $this->isc, 'A', 3, [[1, '10:00', '11:00']]);
    ScheduleConflict::factory()->forGroup($first)->create();
    ($this->mark)($first);
    ($this->observe)($this->poo);
    $count(); // calienta la configuración de reglas, que se carga una sola vez
    $few = $count();
    foreach (['B', 'C', 'D', 'E'] as $code) {
        $group = $this->world->group($this->redes, $this->itic, $code, 5, [[2, '10:00', '11:00']]);
        ($this->mark)($group);
        ($this->observe)($this->redes);
    }

    expect($count())->toBe($few);
});
