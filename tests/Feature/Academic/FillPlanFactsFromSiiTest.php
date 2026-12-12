<?php

use App\Modules\Academic\Actions\FillPlanFactsFromSii;
use App\Modules\Academic\Enums\CareerLevel;
use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| 1.163 (#1134, cierra #281): inicio, término, semestres, créditos, carga y nivel salen del SII (`carreras`,
| `materias_carreras`), con el curado de planes (carrera/retícula → plan). Solo llena lo vacío.
*/

/**
 * @return array<string, string>
 */
function fpfRow(string $carrera, string $reticula, string $clave, string $inicio = '2010-08-02', string $fin = '9999-01-01', string $min = '12', string $max = '36', string $nivel = 'L', string $creditos = '260'): array
{
    return [
        'carrera' => $carrera, 'reticula' => $reticula, 'clave_oficial' => $clave, 'nivel_escolar' => $nivel,
        'carga_minima' => $min, 'carga_maxima' => $max, 'fecha_inicio' => $inicio, 'fecha_termino' => $fin, 'creditos_totales' => $creditos,
    ];
}

function fpfBarePlan(string $code, ?Career $career = null): StudyPlan
{
    return StudyPlan::factory()->for($career ?? Career::factory()->create())->create([
        'code' => $code, 'valid_from' => null, 'semesters_count' => null, 'total_credits' => null,
    ]);
}

it('llena inicio, término, semestres, créditos y carga del plan desde el SII y deja bitácora', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    $result = app(FillPlanFactsFromSii::class)->handle(
        [fpfRow('IS2', '26', 'ISIC-2010-224', inicio: '2010-01-25', fin: '2030-06-30', min: '22', max: '36', creditos: '260')],
        curated: [], semesters: ['IS2/26' => 9],
    );

    $plan->refresh();
    expect($plan->valid_from->toDateString())->toBe('2010-01-25')
        ->and($plan->valid_until->toDateString())->toBe('2030-06-30')
        ->and($plan->semesters_count)->toBe(9)
        ->and($plan->total_credits)->toBe(260)
        ->and([$plan->min_load, $plan->max_load])->toBe([22, 36])
        ->and($result['plans']['ISIC-2010-224'])->toContain('valid_from', 'valid_until', 'semesters_count', 'total_credits', 'min_load', 'max_load')
        ->and(Activity::query()->where('subject_id', $plan->id)->count())->toBe(1);
});

it('fecha_termino 9999-01-01 es sin término', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224', fin: '9999-01-01')], [], []);

    expect($plan->fresh()->valid_until)->toBeNull()->and($plan->fresh()->valid_from->toDateString())->toBe('2010-08-02');
});

it('con clave_oficial repetida toma el renglón de inicio más antiguo', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    app(FillPlanFactsFromSii::class)->handle([
        fpfRow('IS2', '27', 'ISIC-2010-224', inicio: '2014-08-04', min: '10', max: '20'),
        fpfRow('IS2', '26', 'ISIC-2010-224', inicio: '2010-01-25', min: '22', max: '36'),
    ], [], []);

    expect($plan->fresh()->valid_from->toDateString())->toBe('2010-01-25')->and($plan->fresh()->min_load)->toBe(22);
});

it('resuelve el plan con el curado (carrera/retícula) antes que con clave_oficial: la variante recibe su propio renglón', function () {
    $base = StudyPlan::factory()->create(['code' => 'ISIC-2010-224', 'valid_from' => null, 'semesters_count' => null]);
    $variant = StudyPlan::factory()->create(['code' => 'ISIC-2010-224-ISC', 'valid_from' => null, 'min_load' => null, 'max_load' => null]);

    app(FillPlanFactsFromSii::class)->handle([
        fpfRow('IS2', '26', 'ISIC-2010-224', inicio: '2010-01-25', min: '22', max: '36'),
        fpfRow('ISC', '44', 'ISIC-2010-224', inicio: '2014-08-04', min: '12', max: '24'),
    ], curated: ['IS2/26' => 'ISIC-2010-224', 'ISC/44' => 'ISIC-2010-224-ISC'], semesters: ['IS2/26' => 9]);

    expect($base->fresh()->valid_from->toDateString())->toBe('2010-01-25')
        ->and($base->fresh()->semesters_count)->toBe(9)
        ->and($variant->fresh()->valid_from->toDateString())->toBe('2014-08-04')
        ->and($variant->fresh()->min_load)->toBe(12);
});

it('no pisa lo que el plan ya tiene y reporta la diferencia', function () {
    $plan = StudyPlan::factory()->create(['code' => 'ISIC-2010-224', 'valid_from' => '2011-01-01', 'total_credits' => 250, 'semesters_count' => 9]);

    $result = app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224', inicio: '2010-01-25', creditos: '260')], [], ['IS2/26' => 9]);

    expect($plan->fresh()->valid_from->toDateString())->toBe('2011-01-01')
        ->and($plan->fresh()->total_credits)->toBe(250)
        ->and($result['differs'])->toHaveCount(2)
        ->and(implode(' ', $result['differs']))->toContain('ISIC-2010-224', 'valid_from', 'total_credits');
});

it('llena el nivel de la carrera (L licenciatura, P posgrado); con niveles distintos entre sus planes no lo toca y lo reporta', function () {
    $lic = Career::factory()->create(['code' => 'LIC']);
    $mixed = Career::factory()->create(['code' => 'MIX']);
    $post = Career::factory()->create(['code' => 'POS']);
    fpfBarePlan('LIC-1', $lic);
    fpfBarePlan('MIX-1', $mixed);
    fpfBarePlan('MIX-2', $mixed);
    fpfBarePlan('POS-1', $post);

    $result = app(FillPlanFactsFromSii::class)->handle([
        fpfRow('A', '1', 'LIC-1', nivel: 'L'),
        fpfRow('B', '1', 'MIX-1', nivel: 'L'),
        fpfRow('B', '2', 'MIX-2', nivel: 'P'),
        fpfRow('C', '1', 'POS-1', nivel: 'P'),
    ], [], []);

    expect($lic->fresh()->level)->toBe(CareerLevel::Licenciatura)
        ->and($post->fresh()->level)->toBe(CareerLevel::Posgrado)
        ->and($mixed->fresh()->level)->toBeNull()
        ->and($result['careers']['LIC'])->toBe(['level'])
        ->and(implode(' ', $result['conflicts']))->toContain('MIX');
});

it('una carga mínima mayor que la máxima no se escribe y se reporta', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    $result = app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224', min: '40', max: '36')], [], []);

    expect($plan->fresh()->min_load)->toBeNull()->and($plan->fresh()->max_load)->toBeNull()
        ->and($plan->fresh()->valid_from->toDateString())->toBe('2010-08-02')
        ->and(implode(' ', $result['conflicts']))->toContain('ISIC-2010-224');
});

it('reporta los renglones sin plan y los planes sin renglón', function () {
    fpfBarePlan('SIN-RENGLON');

    $result = app(FillPlanFactsFromSii::class)->handle([fpfRow('Z', '9', 'NO-EXISTE')], [], []);

    expect($result['unmatched_rows'])->toBe(['Z/9'])->and($result['plans_without_row'])->toBe(['SIN-RENGLON']);
});

it('es idempotente', function () {
    fpfBarePlan('ISIC-2010-224');
    $rows = [fpfRow('IS2', '26', 'ISIC-2010-224')];

    app(FillPlanFactsFromSii::class)->handle($rows, [], ['IS2/26' => 9]);
    $logged = Activity::query()->count();
    $second = app(FillPlanFactsFromSii::class)->handle($rows, [], ['IS2/26' => 9]);

    expect(Activity::query()->count())->toBe($logged)->and($second['plans'])->toBe([])->and($second['differs'])->toBe([]);
});

it('con --dry-run solo cuenta y no escribe', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    $result = app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224')], [], [], dryRun: true);

    expect($result['plans']['ISIC-2010-224'])->toContain('valid_from')
        ->and($plan->fresh()->valid_from)->toBeNull()
        ->and($plan->fresh()->career->level)->toBeNull()
        ->and(Activity::query()->count())->toBe(0);
});

describe('comando academic:fill-plan-facts-from-sii', function () {
    beforeEach(function () {
        DB::unprepared('create schema if not exists sii_archivo');
        DB::unprepared('drop table if exists sii_archivo.carreras');
        DB::unprepared('drop table if exists sii_archivo.materias_carreras');
    });

    it('sin sii_archivo.carreras avisa y falla', function () {
        $this->artisan('academic:fill-plan-facts-from-sii')->expectsOutputToContain('sii_archivo.carreras')->assertFailed();
    });

    it('lee el archivo del SII y escribe por las Actions', function () {
        DB::unprepared('create table sii_archivo.carreras (_linea integer primary key, carrera text not null default \'\', reticula text not null default \'\', nivel_escolar text not null default \'\', clave_oficial text not null default \'\', carga_maxima text not null default \'\', carga_minima text not null default \'\', fecha_inicio text not null default \'\', fecha_termino text not null default \'\', creditos_totales text not null default \'\')');
        DB::unprepared('create table sii_archivo.materias_carreras (_linea integer primary key, carrera text not null default \'\', reticula text not null default \'\', semestre_reticula text not null default \'\')');
        $row = collect(file(app_path('Modules/Imports/Sii/Curated/planes.csv'), FILE_IGNORE_NEW_LINES))->skip(1)->map(fn (string $line): array => str_getcsv($line, escape: ''))->first();
        [$carrera, $reticula, $planCode] = [$row[0], $row[1], $row[2]];
        $plan = fpfBarePlan($planCode);
        DB::table('sii_archivo.carreras')->insert(['_linea' => 2, 'carrera' => $carrera, 'reticula' => $reticula, 'nivel_escolar' => 'L', 'clave_oficial' => 'OTRA', 'carga_maxima' => '36', 'carga_minima' => '22', 'fecha_inicio' => '2004-08-02', 'fecha_termino' => '9999-01-01', 'creditos_totales' => '260']);
        DB::table('sii_archivo.materias_carreras')->insert([
            ['_linea' => 2, 'carrera' => $carrera, 'reticula' => $reticula, 'semestre_reticula' => '3'],
            ['_linea' => 3, 'carrera' => $carrera, 'reticula' => $reticula, 'semestre_reticula' => '9'],
            ['_linea' => 4, 'carrera' => $carrera, 'reticula' => $reticula, 'semestre_reticula' => ''],
        ]);

        $this->artisan('academic:fill-plan-facts-from-sii', ['--dry-run' => true])->expectsOutputToContain('Simulación')->assertSuccessful();
        expect($plan->fresh()->min_load)->toBeNull();

        $this->artisan('academic:fill-plan-facts-from-sii')->assertSuccessful();
        $plan->refresh();
        expect([$plan->min_load, $plan->max_load, $plan->semesters_count, $plan->total_credits])->toBe([22, 36, 9, 260])
            ->and($plan->valid_from->toDateString())->toBe('2004-08-02')
            ->and($plan->career->level)->toBe(CareerLevel::Licenciatura);
    });
});

it('lee fechas d/m/Y', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224', inicio: '02/08/2010', fin: '15/08/2030')], [], []);

    expect($plan->fresh()->valid_from->toDateString())->toBe('2010-08-02')
        ->and($plan->fresh()->valid_until->toDateString())->toBe('2030-08-15');
});

it('01/01/9999 no escribe término', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    $result = app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224', fin: '01/01/9999')], [], []);

    expect($plan->fresh()->valid_until)->toBeNull()->and($result['unreadable_dates'])->toBe([]);
});

it('una fecha que no se entiende no se escribe y se informa', function () {
    $plan = fpfBarePlan('ISIC-2010-224');

    $result = app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224', inicio: '30/02/2010', fin: 'mañana')], [], []);

    expect($plan->fresh()->valid_from)->toBeNull()->and($plan->fresh()->valid_until)->toBeNull()
        ->and($result['unreadable_dates'])->toHaveCount(2)
        ->and(implode(' ', $result['unreadable_dates']))->toContain('ISIC-2010-224 fecha_inicio', '30/02/2010', 'mañana');
});

it('valid_until vacío no borra un término ya capturado', function () {
    $plan = StudyPlan::factory()->create(['code' => 'ISIC-2010-224', 'valid_from' => '2010-08-02', 'valid_until' => '2030-06-30']);

    app(FillPlanFactsFromSii::class)->handle([fpfRow('IS2', '26', 'ISIC-2010-224', fin: '')], [], []);

    expect($plan->fresh()->valid_until->toDateString())->toBe('2030-06-30');
});
