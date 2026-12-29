<?php

use App\Modules\AcademicLoad\Actions\Offer\ApplyOfferUpload;
use App\Modules\AcademicLoad\Actions\Offer\DiscardOfferUpload;
use App\Modules\AcademicLoad\Actions\Offer\StoreOfferUpload;
use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Actions\Procedures\InstallStoredProcedure;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Procedures\StoredProcedure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| Subida de la oferta académica del SII (tarea 1.231). Los procedimientos reales son privados (ADR-0044) y se prueban en
| nexus-sp; aquí van unos de mentira con la misma firma, para probar lo que hace Nexus alrededor. Datos ficticios.
*/

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
    $this->term = Term::factory()->create(['code' => '20271']);
});

afterEach(function () {
    array_map(unlink(...), glob(sys_get_temp_dir().'/nexus-oferta-*') ?: []);
});

/** Instala los procedimientos de mentira; `$reject` es el motivo con que el de aplicar se niega. */
function offerProcedures(?string $reject = null): void
{
    $review = '{"counts":{"groups":2},"changes":{"added":2,"removed":0,"schedule":0,"teacher":0},"errors":[],"warnings":[],"needs_confirmation":false}';
    $body = $reject === null
        ? "update offer_uploads set status = 'applied', applied_at = clock_timestamp() where id = p_upload; return '{$review}'::jsonb;"
        : "raise exception '{$reject}' using errcode = 'NX001';";
    $sources = [
        'sii_offer_group_rows' => 'create or replace function sp.sii_offer_group_rows(p_upload uuid) returns int language sql as $$ select 1 $$;',
        'sii_offer_session_rows' => 'create or replace function sp.sii_offer_session_rows(p_upload uuid) returns int language sql as $$ select 1 $$;',
        'sii_offer_review' => "create or replace function sp.sii_offer_review(p_upload uuid) returns jsonb language sql as \$\$ select '{$review}'::jsonb \$\$;",
        'sii_offer_apply' => "create or replace function sp.sii_offer_apply(p_upload uuid, p_confirm_removals boolean default false) returns jsonb language plpgsql as \$\$ begin {$body} end \$\$;",
    ];
    app()->instance(ProcedureRegistry::class, $registry = ProcedureRegistry::fromList(array_map(
        fn (string $name): StoredProcedure => new StoredProcedure($name, 1, StoredProcedure::fingerprint($sources[$name]), 'Prueba', 'Prueba'),
        array_keys($sources),
    )));

    foreach ($sources as $name => $sql) {
        app(InstallStoredProcedure::class)->handle($registry->find($name), $sql);
    }
}

function offerFile(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'nexus-oferta-');
    file_put_contents($path, $content);

    return $path;
}

function offerGroupsCsv(string $extra = ''): string
{
    return "periodo,materia,grupo,estatus_grupo,capacidad_grupo,alumnos_inscritos,folio_acta,paralelo_de,exclusivo_carrera,exclusivo_reticula,rfc,seleccionado_en_bloque,tipo_personal,alumnos_preinscritos\r\n"
        ."'20271','1AA       ','A  ',,30,0,,,'ISC',10,'XAXX010101000',,'B',\r\n"
        ."'20271','2BB       ','A  ',,30,0,,'1AA    A         ','IEL',35,,,,\r\n".$extra;
}

function offerSessionsCsv(): string
{
    return "periodo,rfc,tipo_horario,dia_semana,hora_inicial,hora_final,materia,grupo,aula,actividad,consecutivo,vigencia_inicio,vigencia_fin,consecutivo_admvo\r\n"
        ."'20271',,'D',2,01:00:00 p. m.,02:00:00 p. m.,'1AA       ','A  ','203   ',,,,,\r\n";
}

function storeOffer(?string $groups = null, ?string $sessions = null): OfferUpload
{
    return app(StoreOfferUpload::class)->handle(test()->term, offerFile($groups ?? offerGroupsCsv()), 'grupos.csv', offerFile($sessions ?? offerSessionsCsv()), 'horarios.csv', test()->actor);
}

it('sube los renglones recortados, guarda la revisión y no toca la oferta', function () {
    offerProcedures();
    $upload = storeOffer();

    expect($upload->status)->toBe(OfferUploadStatus::Reviewed)
        ->and($upload->summary['counts']['groups'])->toBe(2)
        ->and($upload->base_upload_id)->toBeNull()
        ->and(DB::table('offer_upload_groups')->where('offer_upload_id', $upload->id)->orderBy('line')->get(['materia', 'grupo', 'rfc'])->map(fn ($row): array => (array) $row)->all())
        ->toBe([['materia' => '1AA', 'grupo' => 'A', 'rfc' => 'XAXX010101000'], ['materia' => '2BB', 'grupo' => 'A', 'rfc' => '']])
        ->and(DB::table('offer_upload_sessions')->value('hora_inicial'))->toBe('01:00:00 p. m.')
        ->and(DB::table('offer_groups')->count())->toBe(0);
});

it('sin los procedimientos instalados no sube nada y lo dice', function () {
    expect(fn () => storeOffer())->toThrow(ValidationException::class, 'Falta instalar o actualizar el procedimiento');
    expect(OfferUpload::query()->count())->toBe(0);
});

it('rechaza los archivos cruzados y los renglones que no se pueden leer', function () {
    offerProcedures();

    expect(fn () => storeOffer(offerSessionsCsv(), offerGroupsCsv()))->toThrow(ValidationException::class, 'No es el archivo grupos del SII')
        ->and(fn () => storeOffer(offerGroupsCsv("'20271','3CC'\r\n'20271','4DD       ','A  ',,30,0,,,'IEL',35,,,,\r\n")))->toThrow(ValidationException::class, 'No se pudieron leer');
    expect(OfferUpload::query()->count())->toBe(0);
});

it('una subida nueva descarta la que seguía por aplicar y borra sus renglones', function () {
    offerProcedures();
    $first = storeOffer();
    $second = storeOffer();

    expect($first->fresh()->status)->toBe(OfferUploadStatus::Discarded)
        ->and(DB::table('offer_upload_groups')->distinct()->pluck('offer_upload_id')->all())->toBe([$second->id])
        ->and(fn () => app(DiscardOfferUpload::class)->handle($first->fresh(), $this->actor))->toThrow(ValidationException::class);
});

it('aplicar deja quién y la bitácora, y la siguiente subida parte de esa', function () {
    offerProcedures();
    $upload = storeOffer();
    app(ApplyOfferUpload::class)->handle($upload, $this->actor);

    expect($upload->status)->toBe(OfferUploadStatus::Applied)
        ->and($upload->applied_by)->toBe($this->actor->id)
        ->and(Activity::query()->where('event', 'offer_upload_applied')->sole()->causer_id)->toBe($this->actor->id)
        ->and(storeOffer()->base_upload_id)->toBe($upload->id);
});

it('si el procedimiento se niega, su motivo llega a la persona y nada queda aplicado', function () {
    offerProcedures(reject: 'La subida quita 927 grupos: falta confirmarlo.');
    $upload = storeOffer();

    expect(fn () => app(ApplyOfferUpload::class)->handle($upload, $this->actor))->toThrow(ValidationException::class, 'La subida quita 927 grupos: falta confirmarlo.');
    expect($upload->fresh()->status)->toBe(OfferUploadStatus::Reviewed)
        ->and(Activity::query()->where('event', 'offer_upload_applied')->count())->toBe(0);
});
