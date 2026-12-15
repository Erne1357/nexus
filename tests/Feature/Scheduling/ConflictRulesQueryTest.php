<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\SetRuleParameters;
use App\Modules\Core\Actions\SetRuleState;
use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Scheduling\Queries\ConflictRulesQuery;
use Illuminate\Support\Facades\DB;

/*
| ConflictRulesQuery: lo que lee «Reglas de la carga» (RC-01, RC-02, RC-06).
*/

beforeEach(function () {
    $this->query = app(ConflictRulesQuery::class);
});

it('RC-01: lista los choques agrupados por familia con su estado de fábrica', function () {
    $list = $this->query->list();

    expect(array_map(fn ($group) => $group['family'], $list['groups']))->toBe([
        ConflictRuleFamily::Teachers, ConflictRuleFamily::Rooms, ConflictRuleFamily::Groups, ConflictRuleFamily::Structure,
    ]);

    $rows = collect($list['groups'])->flatMap(fn ($group) => $group['rules'])->keyBy('id');

    expect($rows['HC-03']->state)->toBe(RuleState::Warns)
        ->and($rows['HC-12']->state)->toBe(RuleState::Warns)
        ->and($rows['HC-01']->state)->toBe(RuleState::Blocks)
        ->and($rows['HC-01']->lock->kind)->toBe('physical')
        ->and($rows['HC-24']->isNew)->toBeTrue()
        ->and($rows['HC-24']->lock->guidelineArticle)->not->toBeNull()
        ->and($rows['HC-05']->isNew)->toBeFalse()
        ->and($list['process'])->not->toBeEmpty();
});

it('RC-01: las cifras del segmentado cuentan todas las reglas por estado', function () {
    $counts = $this->query->list()['counts'];

    expect($counts['all'])->toBe(count(ConflictRuleCatalog::all()))
        ->and($counts['blocks'] + $counts['warns'] + $counts['off'])->toBe($counts['all']);

    // Filtrar o buscar no mueve las cifras.
    expect($this->query->list('ventana', RuleState::Warns)['counts'])->toBe($counts);
});

it('filtra por búsqueda sin acentos ni mayúsculas, por estado y por solo con excepciones', function () {
    $ids = fn (array $list) => collect($list['groups'])->flatMap(fn ($g) => $g['rules'])->pluck('id')->all();

    expect($ids($this->query->list('VENTANA')))->toContain('HC-04')
        ->and($ids($this->query->list('docente en bloque no disponible')))->toBe(['HC-09'])
        ->and($ids($this->query->list('Capacidad del salon')))->toContain('HC-05');

    $warns = collect($this->query->list('', RuleState::Warns)['groups'])->flatMap(fn ($g) => $g['rules']);
    expect($warns)->not->toBeEmpty()->and($warns->every(fn ($r) => $r->state === RuleState::Warns))->toBeTrue();

    RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => departmentKey(10), 'state' => 'blocks']);

    $withExceptions = collect($this->query->list('', null, true)['groups'])->flatMap(fn ($g) => $g['rules']);
    expect($withExceptions->pluck('id')->all())->toBe(['HC-03'])->and($withExceptions->first()->exceptions)->toBe(1);
});

it('lee la lista sin consultas por regla', function () {
    DB::enableQueryLog();
    $this->query->list();

    expect(count(DB::getQueryLog()))->toBeLessThan(8);
});

it('RC-02: el detalle trae las excepciones por departamento con su estado y motivo', function () {
    $admin = User::factory()->create(['name' => 'Ana Prueba']);
    $department = Department::factory()->create(['name' => 'Sistemas y Computación']);
    app(SetRuleState::class)->handle($admin, 'HC-03', $department->id, RuleState::Blocks, 'Cierra por semestre');

    $detail = $this->query->detail('HC-03');

    expect($detail->state)->toBe(RuleState::Warns)
        ->and($detail->defaultState)->toBe(RuleState::Warns)
        ->and($detail->effect)->toBe(ConflictRulesQuery::EFFECTS['warns'])
        ->and($detail->exceptions)->toHaveCount(1)
        ->and($detail->exceptions[0]['departmentName'])->toBe('Sistemas y Computación')
        ->and($detail->exceptions[0]['state'])->toBe(RuleState::Blocks)
        ->and($detail->exceptions[0]['reason'])->toBe('Cierra por semestre')
        ->and($detail->exceptions[0]['updatedBy'])->toBe('Ana Prueba');

    $hc08 = $this->query->detail('HC-08');
    expect($hc08->articles[0]['label'])->toBe('Art. 147')
        ->and($this->query->detail('SC-01')->effect)->toBe(ConflictRulesQuery::EFFECT_SOFT_WARNS);
});

it('el detalle de una preferencia trae su peso y el de una regla sus parámetros declarados', function () {
    $sc = $this->query->detail('SC-01');
    $weight = collect($sc->parameters)->firstWhere('key', 'solver.soft_weights');

    expect($weight['field'])->toBe('sc_01')->and($weight['value'])->toBe(10);

    $keys = collect($this->query->detail('HC-08')->parameters)->pluck('key')->all();
    expect($keys)->toContain('staffing.extra_hours_tolerance');
});

it('departmentsFor no ofrece los departamentos que ya tienen excepción ni los inactivos', function () {
    $taken = Department::factory()->create(['name' => 'Con excepción']);
    $free = Department::factory()->create(['name' => 'Libre']);
    Department::factory()->create(['name' => 'Inactivo', 'is_active' => false]);
    RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => $taken->id, 'state' => 'blocks']);

    $ids = collect($this->query->departmentsFor('HC-03'))->pluck('id')->all();

    expect($ids)->toBe([$free->id])
        ->and(collect($this->query->departmentsFor('HC-05'))->pluck('id')->all())->toContain($taken->id, $free->id);
});

it('RC-06: el historial trae motivo, quién y cuándo, más reciente primero', function () {
    $admin = User::factory()->create(['name' => 'Ana Prueba']);
    $this->travel(-2)->hours();
    app(SetRuleState::class)->handle($admin, 'HC-05', null, RuleState::Warns, 'Primer cambio');
    $this->travelBack();
    app(SetRuleParameters::class)->handle($admin, 'HC-08', ['staffing.extra_hours_tolerance' => 3], 'Segundo cambio');
    app(SetRuleState::class)->handle($admin, 'HC-05', null, RuleState::Blocks, 'Tercer cambio');

    $history = $this->query->history('HC-05');

    expect(array_column($history, 'reason'))->toBe(['Tercer cambio', 'Primer cambio'])
        ->and($history[0]['who'])->toBe('Ana Prueba')
        ->and($history[0]['when']->greaterThan($history[1]['when']))->toBeTrue()
        ->and($history[1]['what'])->toContain('HC-05');

    $all = $this->query->historyAll();
    expect(array_column($all, 'rule'))->toBe(['HC-05', 'HC-08', 'HC-05']);
});

it('detail devuelve null para un id que no está en el catálogo', function () {
    expect($this->query->detail('HC-99'))->toBeNull();
});
