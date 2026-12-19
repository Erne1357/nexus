<?php

use App\Modules\Academic\Actions\MovePlacement;
use App\Modules\Academic\Models\Specialty;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\PlanGridEditorQuery;
use App\Modules\Core\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| MovePlacement (tarea 1.167, D21, RE3, #278): mueve una materia a un semestre y a una altura dentro de su sección (tronco
| común o su especialidad), en una transacción y con una sola bitácora de orden.
*/

beforeEach(function () {
    $this->plan = StudyPlan::factory()->create(['code' => 'ISIC-2010-224', 'semesters_count' => 9]);
    $this->user = User::factory()->admin()->create();
    $this->subject = fn (string $code): Subject => Subject::factory()->create(['code' => $code, 'name' => "Materia {$code}"]);
    $this->software = Specialty::factory()->for($this->plan)->create(['code' => 'ISIC-ISW-2020']);

    // Semestre 1: tronco AAA, BBB; semestre 3: tronco CCC, DDD, EEE y especialidad SW1, SW2.
    $this->a = placeInPlan($this->plan, ($this->subject)('AAA-1'));
    $this->b = placeInPlan($this->plan, ($this->subject)('BBB-1'));
    foreach (['CCC-1', 'DDD-1', 'EEE-1'] as $code) {
        placeInPlan($this->plan, ($this->subject)($code), 3);
    }
    $this->sw1 = placeInPlan($this->plan, ($this->subject)('SW1-1'), 3, $this->software);
    $this->sw2 = placeInPlan($this->plan, ($this->subject)('SW2-1'), 3, $this->software);
    $this->order = fn (int $semester): array => array_column(app(PlanGridEditorQuery::class)->forPlan($this->plan)['semesters'][$semester], 'code');
});

it('D21: mueve a otro semestre en la altura pedida dentro de su sección', function () {
    $moved = app(MovePlacement::class)->handle($this->a, 3, 2, $this->user);

    expect($moved->semester)->toBe(3)
        ->and(($this->order)(3))->toBe(['CCC-1', 'AAA-1', 'DDD-1', 'EEE-1', 'SW1-1', 'SW2-1'])
        ->and(($this->order)(1))->toBe(['BBB-1']);
});

it('D21: una materia de especialidad se queda en su sección al moverse', function () {
    app(MovePlacement::class)->handle($this->sw2, 3, 1, $this->user);

    expect(($this->order)(3))->toBe(['CCC-1', 'DDD-1', 'EEE-1', 'SW2-1', 'SW1-1'])
        ->and($this->sw2->fresh()->specialty_id)->toBe($this->software->id);
});

it('una altura fuera de rango queda al principio o al final de la sección', function () {
    app(MovePlacement::class)->handle($this->a, 3, 99, $this->user);
    expect(($this->order)(3))->toBe(['CCC-1', 'DDD-1', 'EEE-1', 'AAA-1', 'SW1-1', 'SW2-1']);

    app(MovePlacement::class)->handle($this->a->fresh(), 3, 1, $this->user);
    expect(($this->order)(3))->toBe(['AAA-1', 'CCC-1', 'DDD-1', 'EEE-1', 'SW1-1', 'SW2-1']);
});

it('reordena dentro de su semestre sin cambiar de semestre', function () {
    app(MovePlacement::class)->handle($this->b, 1, 1, $this->user);

    expect(($this->order)(1))->toBe(['BBB-1', 'AAA-1']);
});

it('sin cambio no escribe bitácora', function () {
    app(MovePlacement::class)->handle($this->a, 1, 1, $this->user);
    app(MovePlacement::class)->handle($this->a->fresh(), 1, 1, $this->user);
    $before = Activity::count();

    app(MovePlacement::class)->handle($this->a->fresh(), 1, 1, $this->user);

    expect(Activity::count())->toBe($before);
});

it('cambiar de semestre y de altura deja una bitácora del lugar y una del orden', function () {
    app(MovePlacement::class)->handle($this->a, 3, 2, $this->user);

    expect(Activity::query()->where('description', 'like', 'Cambió el lugar%')->count())->toBe(1)
        ->and(Activity::query()->where('description', 'like', 'Reordenó las materias del semestre 3%')->count())->toBe(1);
});

it('una altura menor que 1 se rechaza sin tocar nada', function (int $height) {
    expect(fn () => app(MovePlacement::class)->handle($this->a, 3, $height, $this->user))->toThrow(ValidationException::class)
        ->and($this->a->fresh()->semester)->toBe(1);
})->with([0, -2]);

it('un semestre fuera del plan se rechaza y no deja la materia a medias', function () {
    expect(fn () => app(MovePlacement::class)->handle($this->a, 10, 1, $this->user))->toThrow(ValidationException::class)
        ->and($this->a->fresh()->semester)->toBe(1);
});
