<?php

use App\Modules\Academic\Actions\UpdateCareer;
use App\Modules\Academic\Actions\UpdateStudyPlan;
use App\Modules\Academic\Enums\CareerLevel;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| 1.163 (#1134): el término y la carga mínima y máxima del plan, y el nivel de la carrera, vienen del SII y se editan
| por las Actions con bitácora.
*/

it('UpdateStudyPlan guarda el término y la carga mínima y máxima con bitácora', function () {
    $plan = StudyPlan::factory()->create(['valid_from' => '2010-08-02']);

    app(UpdateStudyPlan::class)->handle($plan, ['valid_until' => '2030-06-30', 'min_load' => 22, 'max_load' => 36]);

    expect($plan->fresh()->only(['min_load', 'max_load']))->toBe(['min_load' => 22, 'max_load' => 36])
        ->and($plan->fresh()->valid_until->toDateString())->toBe('2030-06-30')
        ->and(Activity::where('subject_id', $plan->id)->sole()->attribute_changes['attributes'])->toHaveKeys(['valid_until', 'min_load', 'max_load']);
});

it('rechaza una carga mínima mayor que la máxima', function () {
    $plan = StudyPlan::factory()->create();

    expect(fn () => app(UpdateStudyPlan::class)->handle($plan, ['min_load' => 40, 'max_load' => 36]))
        ->toThrow(ValidationException::class);
    expect(fn () => app(UpdateStudyPlan::class)->handle($plan, ['max_load' => 10, 'min_load' => 12]))
        ->toThrow(ValidationException::class);
});

it('rechaza un término anterior al inicio', function () {
    $plan = StudyPlan::factory()->create(['valid_from' => '2010-08-02']);

    expect(fn () => app(UpdateStudyPlan::class)->handle($plan, ['valid_until' => '2010-01-01']))
        ->toThrow(ValidationException::class);
});

it('UpdateCareer guarda el nivel y rechaza uno que no es licenciatura ni posgrado', function () {
    $career = Career::factory()->create();

    app(UpdateCareer::class)->handle($career, ['level' => CareerLevel::Posgrado]);
    expect($career->fresh()->level)->toBe(CareerLevel::Posgrado);

    app(UpdateCareer::class)->handle($career, ['level' => 'licenciatura']);
    expect($career->fresh()->level)->toBe(CareerLevel::Licenciatura);

    expect(fn () => app(UpdateCareer::class)->handle($career, ['level' => 'bachillerato']))
        ->toThrow(ValidationException::class);
});

it('la base rechaza un nivel fuera de su CHECK', function () {
    $id = Career::factory()->create()->id;

    expect(fn () => DB::table('careers')->where('id', $id)->update(['level' => 'bachillerato']))->toThrow(QueryException::class);
});

it('CareerLevel::fromSii acepta L y P sin importar espacios ni mayúsculas', function () {
    expect(CareerLevel::fromSii(' l '))->toBe(CareerLevel::Licenciatura)
        ->and(CareerLevel::fromSii('P'))->toBe(CareerLevel::Posgrado)
        ->and(CareerLevel::fromSii('X'))->toBeNull()
        ->and(CareerLevel::fromSii(null))->toBeNull();
});
