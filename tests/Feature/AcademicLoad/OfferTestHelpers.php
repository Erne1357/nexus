<?php

use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Actions\Procedures\InstallStoredProcedure;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Procedures\StoredProcedure;

/*
| Lo común de las pruebas de la oferta del SII (tareas 1.231 y 1.232): los procedimientos de mentira, los archivos
| ficticios y los grupos ya aplicados.
*/

/** Instala los procedimientos de mentira; `$reject` es el motivo con que el de aplicar se niega. */
function offerProcedures(?string $reject = null): void
{
    $review = '{"counts":{"groups":2,"current_groups":0},"changes":{"added":2,"removed":0,"schedule":0,"teacher":0,"rows":{"added":[{"sii_code":"2KD","code":"H","subject":"Física de Prueba","before":null,"after":"1/14:00:00/15:00:00/303,2/14:00:00/15:00:00/303,3/14:00:00/15:00:00/303"}]}},"errors":[],"warnings":[],"needs_confirmation":false}';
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

/** La oferta aplicada del periodo, con quien la subió. */
function appliedOffer(Term $term): OfferUpload
{
    return OfferUpload::query()->create([
        'term_id' => $term->id,
        'user_id' => User::factory()->admin()->create()->id,
        'groups_file' => 'grupos.csv',
        'groups_sha256' => str_repeat('a', 64),
        'sessions_file' => 'horarios.csv',
        'sessions_sha256' => str_repeat('b', 64),
        'status' => OfferUploadStatus::Applied,
        'applied_at' => now(),
    ]);
}

/**
 * Un grupo de la oferta, como lo deja `sp.sii_offer_apply`.
 *
 * @param  list<array{int, string, string, ?string}>  $sessions  día, inicio, fin y salón
 */
function offeredGroup(OfferUpload $upload, StudyPlanSubject $place, string $code, array $sessions, ?string $rfc = null): OfferGroup
{
    $group = OfferGroup::query()->forceCreate([
        'term_id' => $upload->term_id,
        'sii_code' => 'S'.$place->subject->code,
        'code' => $code,
        'subject_id' => $place->subject_id,
        'study_plan_id' => $place->study_plan_id,
        'teacher_rfc' => $rfc,
        'capacity' => 37,
        'enrolled' => 29,
        'offer_upload_id' => $upload->id,
    ]);

    foreach ($sessions as [$day, $start, $end, $room]) {
        $group->sessions()->forceCreate(['day' => $day, 'starts_at' => $start, 'ends_at' => $end, 'room_code' => $room, 'teacher_rfc' => $rfc]);
    }

    return $group;
}
