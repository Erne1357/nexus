<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\PositionMailbox;
use App\Modules\Core\Models\User;
use Illuminate\Testing\PendingCommand;
use Spatie\Activitylog\Models\Activity;

/*
| CE-02 (tarea 1.100): el comando de una sola vez `academic:position-mailboxes-from-org-chart` lee un CSV de
| `storage/app/imports/` (`area,titular,correo`), ubica la unidad de cada área sin distinguir acentos ni mayúsculas y deja
| el buzón de su puesto titular, y el correo del departamento si es académico. No pisa, no crea unidades, reporta lo que
| no encuentra, escribe con bitácora y con `--dry-run` solo cuenta.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx', 'nexus.institutional_email_domains' => ['cdjuarez.tecnm.mx']]);
    $this->file = 'prueba-jefaturas-'.uniqid().'.csv';
    $this->csv = function (array $rows): void {
        $lines = ['area,titular,correo', ...array_map(fn (array $row): string => '"'.implode('","', $row).'"', $rows)];
        @mkdir(storage_path('app/imports'), 0775, true);
        file_put_contents(storage_path('app/imports/'.$this->file), implode("\n", $lines));
    };

    $this->direccion = OrgUnit::query()->where('code', 'DIRECCION')->firstOrFail();
    $this->academica = OrgUnit::query()->where('code', 'SUB-ACADEMICA')->firstOrFail();
    $this->metal = Department::factory()->create(['code' => '110200', 'name' => 'Metal Mecánica']);
    $this->escolares = OrgUnit::factory()->create(['code' => 'SE', 'name' => 'Departamento de Servicios Escolares', 'kind' => OrgUnitKind::Departamento]);
});

afterEach(function () {
    @unlink(storage_path('app/imports/'.$this->file));
});

function runOrgChart(array $options = []): PendingCommand
{
    return test()->artisan('academic:position-mailboxes-from-org-chart', ['--file' => test()->file, ...$options]);
}

it('CE-02: con --dry-run dice qué haría por fila y no escribe', function () {
    ($this->csv)([['Dirección', 'X', 'direccion@cdjuarez.tecnm.mx'], ['Servicios Escolares', 'X', 'jefatura_se@cdjuarez.tecnm.mx'], ['Inexistente', 'X', 'nada@cdjuarez.tecnm.mx']]);

    runOrgChart(['--dry-run' => true])
        ->expectsOutputToContain('Sin escribir (--dry-run). Áreas: 3 · Buzones por crear: 2 · Ya tenían ese buzón: 0 · Omitidas: 1')
        ->assertSuccessful();

    expect(PositionMailbox::query()->count())->toBe(0);
});

it('CE-02: crea el buzón del puesto titular de cada unidad, con bitácora y sin distinguir acentos ni mayúsculas', function () {
    $admin = User::factory()->admin()->create(['username' => 'admin.prueba']);
    ($this->csv)([
        ['DIRECCIÓN', 'X', 'Direccion@cdjuarez.tecnm.mx'],
        ['subdireccion academica', 'X', 'sacademica@cdjuarez.tecnm.mx'],
        ['Servicios ESCOLARES', 'X', 'jefatura_se@cdjuarez.tecnm.mx'],
        ['Metal-Mecánica', 'X', 'jefatura_mm@cdjuarez.tecnm.mx'],
    ]);

    runOrgChart(['--user' => 'admin.prueba'])->assertSuccessful();

    $byUnit = PositionMailbox::query()->get()->keyBy('org_unit_id');

    expect($byUnit)->toHaveCount(4)
        ->and($byUnit[$this->direccion->id])->role->toBe(Role::Directivo)->email->toBe('direccion@cdjuarez.tecnm.mx')
        ->and($byUnit[$this->academica->id])->role->toBe(Role::Subdireccion)
        ->and($byUnit[$this->escolares->id])->role->toBe(Role::JefeDepartamento)->email->toBe('jefatura_se@cdjuarez.tecnm.mx')
        ->and($byUnit[$this->metal->id])->role->toBe(Role::JefeDepartamento)
        ->and($this->metal->fresh()->email)->toBe('jefatura_mm@cdjuarez.tecnm.mx')
        ->and(Activity::query()->where('subject_type', (new PositionMailbox)->getMorphClass())->pluck('causer_id')->unique()->all())->toBe([$admin->id]);
});

it('CE-02: es idempotente', function () {
    ($this->csv)([['Servicios Escolares', 'X', 'jefatura_se@cdjuarez.tecnm.mx'], ['Metal Mecánica', 'X', 'jefatura_mm@cdjuarez.tecnm.mx']]);

    runOrgChart()->assertSuccessful();
    $logs = Activity::query()->count();

    runOrgChart()->expectsOutputToContain('Buzones por crear: 0 · Ya tenían ese buzón: 2 · Omitidas: 0 · Correos de departamento por escribir: 0')->assertSuccessful();

    expect(PositionMailbox::query()->count())->toBe(2)->and(Activity::query()->count())->toBe($logs);
});

it('CE-02: no pisa un buzón ni un correo de departamento distintos, y lo reporta', function () {
    PositionMailbox::factory()->create(['role' => Role::JefeDepartamento, 'org_unit_id' => $this->escolares->id, 'email' => 'otro_se@cdjuarez.tecnm.mx']);
    $this->metal->update(['email' => 'viejo_mm@cdjuarez.tecnm.mx']);
    ($this->csv)([['Servicios Escolares', 'X', 'jefatura_se@cdjuarez.tecnm.mx'], ['Metal Mecánica', 'X', 'jefatura_mm@cdjuarez.tecnm.mx']]);

    runOrgChart()
        ->expectsOutputToContain('omitido, su puesto ya tiene el buzón otro_se@cdjuarez.tecnm.mx')
        ->expectsOutputToContain('su departamento ya tiene el correo viejo_mm@cdjuarez.tecnm.mx (no se cambia)')
        ->assertSuccessful();

    expect(PositionMailbox::query()->where('org_unit_id', $this->escolares->id)->sole()->email)->toBe('otro_se@cdjuarez.tecnm.mx')
        ->and($this->metal->fresh()->email)->toBe('viejo_mm@cdjuarez.tecnm.mx');
});

it('CE-02: reporta el área que no existe, que coincide con varias, sin correo o con correo ajeno, sin crear unidades', function () {
    OrgUnit::factory()->create(['code' => 'X1', 'name' => 'Oficina Doble']);
    OrgUnit::factory()->create(['code' => 'X2', 'name' => 'Departamento de Oficina Doble']);
    OrgUnit::factory()->inactive()->create(['code' => 'OLD', 'name' => 'Oficina Vieja']);
    $units = OrgUnit::query()->count();
    ($this->csv)([['Área Fantasma', 'X', 'f@cdjuarez.tecnm.mx'], ['Oficina Doble', 'X', 'd@cdjuarez.tecnm.mx'], ['Oficina Vieja', 'X', 'v@cdjuarez.tecnm.mx'], ['Servicios Escolares', 'X', ''], ['Dirección', 'X', 'dir@gmail.com']]);

    runOrgChart()
        ->expectsOutputToContain('Omitida: no existe en el Organigrama')
        ->expectsOutputToContain('Omitida: coincide con varias unidades (X1, X2)')
        ->expectsOutputToContain('Omitida: no trae correo')
        ->expectsOutputToContain('Omitida: no es un correo institucional')
        ->assertSuccessful();

    expect(PositionMailbox::query()->count())->toBe(0)->and(OrgUnit::query()->count())->toBe($units);
});

it('CE-02: un correo que ya es el buzón de otro puesto se reporta y no detiene el resto', function () {
    PositionMailbox::factory()->create(['role' => Role::JefeDepartamento, 'org_unit_id' => $this->metal->id, 'email' => 'repetido@cdjuarez.tecnm.mx']);
    ($this->csv)([['Servicios Escolares', 'X', 'repetido@cdjuarez.tecnm.mx'], ['Dirección', 'X', 'direccion@cdjuarez.tecnm.mx']]);

    runOrgChart()->expectsOutputToContain('omitido, ese correo ya es el buzón de otro puesto')->assertSuccessful();

    expect(PositionMailbox::query()->where('email', 'direccion@cdjuarez.tecnm.mx')->exists())->toBeTrue()
        ->and(PositionMailbox::query()->where('org_unit_id', $this->escolares->id)->exists())->toBeFalse();
});

it('CE-02: un usuario o un archivo que no existen detienen el comando sin escribir', function () {
    ($this->csv)([['Dirección', 'X', 'direccion@cdjuarez.tecnm.mx']]);

    runOrgChart(['--user' => 'nadie'])->expectsOutputToContain('No existe el usuario nadie.')->assertFailed();
    $this->artisan('academic:position-mailboxes-from-org-chart', ['--file' => 'no-existe.csv'])->expectsOutputToContain('No encuentro el archivo')->assertFailed();

    expect(PositionMailbox::query()->count())->toBe(0);
});
