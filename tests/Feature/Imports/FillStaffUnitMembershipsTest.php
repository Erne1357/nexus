<?php

use App\Modules\Core\Enums\MembershipSource;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Models\User;
use App\Modules\Imports\Actions\FillStaffUnitMemberships;
use App\Modules\Imports\Sii\AreaUnits;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| `imports:fill-staff-units` (CO-13): llena la adscripción del personal desde `sii_archivo.docentes.clave_area` con el
| organigrama curado. Una sola vez, idempotente, con --dry-run. Arman un `sii_archivo` mínimo dentro de la transacción de
| la prueba (DDL transaccional de PostgreSQL). RFC inventados.
*/

beforeEach(function () {
    DB::unprepared('create schema if not exists sii_archivo');
    DB::unprepared('drop table if exists sii_archivo.docentes');
    DB::unprepared('create table sii_archivo.docentes (_linea integer primary key, rfc text not null, clave_area text not null)');

    $this->unit = communicationUnit();
    $this->hr = OrgUnit::factory()->create(['code' => 'RECURSOS-HUMANOS', 'name' => 'Departamento de Recursos Humanos', 'kind' => OrgUnitKind::Departamento]);
    $this->rosa = User::factory()->create(['name' => 'Rosa Ruiz', 'username' => 'PRUE800101AB1']);
    $this->beto = User::factory()->create(['name' => 'Beto Báez', 'username' => 'PRUE800101AB2']);

    DB::table('sii_archivo.docentes')->insert([
        ['_linea' => 2, 'rfc' => 'PRUE800101AB1', 'clave_area' => '120300'],
        ['_linea' => 3, 'rfc' => 'PRUE800101AB2', 'clave_area' => '120302'],
        ['_linea' => 4, 'rfc' => 'PRUE800101AB2', 'clave_area' => '130300'],
        ['_linea' => 5, 'rfc' => 'NOEX800101AA1', 'clave_area' => '120300'],
        ['_linea' => 6, 'rfc' => 'PRUE800101AB1', 'clave_area' => '160000'],
    ]);
});

it('CO-13: el organigrama curado lleva Comunicación y sus oficinas a COMUNICACION, y los comités a ninguna unidad', function () {
    $codes = AreaUnits::fromCsv();

    expect($codes['120300'])->toBe('COMUNICACION')
        ->and($codes['120302'])->toBe('COMUNICACION')
        ->and($codes['130300'])->toBe('RECURSOS-HUMANOS')
        ->and($codes['110600'])->toBe('110600')
        ->and($codes['110102'])->toBe('110100')
        ->and($codes)->not->toHaveKey('160000');
});

it('CO-13: adscribe a cada persona con cuenta a la unidad de su área del SII y deja bitácora', function () {
    $result = app(FillStaffUnitMemberships::class)->handle();

    expect($result)->toBe(['added' => 3, 'already' => 0, 'no_account' => 1, 'unmapped' => 1])
        ->and(StaffUnitMembership::query()->where('source', MembershipSource::Sii)->count())->toBe(3)
        ->and(StaffUnitMembership::query()->where('user_id', $this->beto->id)->pluck('org_unit_id')->sort()->values()->all())->toBe(collect([$this->unit->id, $this->hr->id])->sort()->values()->all())
        ->and(Activity::query()->where('subject_id', $this->rosa->id)->pluck('description')->all())->toBe(['Adscribió a Rosa Ruiz a Departamento de Comunicación y Difusión desde el SII']);
});

it('CO-13: con --dry-run solo cuenta y no escribe', function () {
    $this->artisan('imports:fill-staff-units', ['--dry-run' => true])
        ->expectsOutputToContain('Agregaría 3 adscripciones')
        ->assertSuccessful();

    expect(StaffUnitMembership::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

it('CO-13: es idempotente y no regresa una adscripción que el admin quitó', function () {
    StaffUnitMembership::factory()->inactive()->create(['user_id' => $this->rosa->id, 'org_unit_id' => $this->unit->id]);

    $this->artisan('imports:fill-staff-units')->expectsOutputToContain('Agregó 2 adscripciones; 1 ya estaban')->assertSuccessful();

    expect(app(FillStaffUnitMemberships::class)->handle())->toBe(['added' => 0, 'already' => 3, 'no_account' => 1, 'unmapped' => 1])
        ->and(StaffUnitMembership::query()->where('user_id', $this->rosa->id)->sole()->is_active)->toBeFalse();
});

it('CO-13: sin la exportación archivada avisa y falla', function () {
    DB::unprepared('drop table sii_archivo.docentes');

    $this->artisan('imports:fill-staff-units')->expectsOutputToContain('corre antes imports:migrate-sii')->assertFailed();
});
