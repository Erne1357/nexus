<?php

namespace App\Modules\AcademicLoad\Actions\Offer;

use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Enums\ProcedureState;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Queries\StoredProcedureStatusQuery;
use App\Modules\Core\Support\PostgresCopy;
use App\Modules\Imports\Sii\SiiCsvReader;
use App\Modules\Imports\Sii\SiiFile;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sube los archivos `grupos` y `horarios` del SII de un periodo y los revisa con `sp.sii_offer_review` (tarea 1.231,
 * ADR-0044). No cambia la oferta: devuelve la subida con su resumen, para que la persona la aplique o la descarte. Una
 * subida del mismo periodo que seguía por aplicar se descarta.
 */
final class StoreOfferUpload
{
    /** Los procedimientos sin los que no se puede subir. */
    private const array PROCEDURES = ['sii_offer_group_rows', 'sii_offer_session_rows', 'sii_offer_review', 'sii_offer_apply'];

    private const array GROUP_COLUMNS = ['periodo', 'materia', 'grupo', 'capacidad_grupo', 'alumnos_inscritos', 'paralelo_de', 'rfc'];

    private const array SESSION_COLUMNS = ['periodo', 'rfc', 'tipo_horario', 'dia_semana', 'hora_inicial', 'hora_final', 'materia', 'grupo', 'aula'];

    public function __construct(
        private readonly ProcedureRegistry $registry,
        private readonly StoredProcedureStatusQuery $procedures,
        private readonly DiscardOfferUpload $discard,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Term $term, string $groupsPath, string $groupsName, string $sessionsPath, string $sessionsName, User $actor): OfferUpload
    {
        $this->assertProcedures();
        $groups = $this->reader($groupsPath, SiiFile::Grupos, 'groups');
        $sessions = $this->reader($sessionsPath, SiiFile::Horarios, 'sessions');

        return DB::transaction(function () use ($term, $groups, $groupsPath, $groupsName, $sessions, $sessionsPath, $sessionsName, $actor): OfferUpload {
            DB::select('select pg_advisory_xact_lock(hashtext(?), hashtext(?))', ['sii_offer', $term->id]);

            foreach (OfferUpload::query()->where('term_id', $term->id)->where('status', OfferUploadStatus::Reviewed)->get() as $pending) {
                $this->discard->handle($pending, $actor);
            }

            $upload = OfferUpload::query()->create([
                'term_id' => $term->id,
                'user_id' => $actor->id,
                'groups_file' => $groupsName,
                'groups_sha256' => hash_file('sha256', $groupsPath),
                'sessions_file' => $sessionsName,
                'sessions_sha256' => hash_file('sha256', $sessionsPath),
                'status' => OfferUploadStatus::Reviewed,
                'base_upload_id' => OfferUpload::query()->where('term_id', $term->id)->where('status', OfferUploadStatus::Applied)->orderByDesc('applied_at')->orderByDesc('id')->value('id'),
            ]);

            PostgresCopy::into('offer_upload_groups', ['offer_upload_id', 'line', ...self::GROUP_COLUMNS], $this->rows($groups, self::GROUP_COLUMNS, $upload));
            $this->assertReadable($groups, 'groups');
            PostgresCopy::into('offer_upload_sessions', ['offer_upload_id', 'line', ...self::SESSION_COLUMNS], $this->rows($sessions, self::SESSION_COLUMNS, $upload));
            $this->assertReadable($sessions, 'sessions');

            $upload->update(['summary' => json_decode(DB::scalar('select sp.sii_offer_review(?)', [$upload->id]), true, flags: JSON_THROW_ON_ERROR)]);

            return $upload;
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertProcedures(): void
    {
        foreach (self::PROCEDURES as $name) {
            $procedure = $this->registry->find($name);

            if ($procedure === null || $this->procedures->statusOf($procedure)->state !== ProcedureState::Current) {
                throw ValidationException::withMessages(['groups' => "Falta instalar o actualizar el procedimiento {$name} en este servidor. Avise al administrador."]);
            }
        }
    }

    /**
     * @throws ValidationException
     */
    private function reader(string $path, SiiFile $file, string $field): SiiCsvReader
    {
        $reader = new SiiCsvReader($path, $file);
        $missing = array_diff($file->headers(), $reader->header());

        if ($missing !== []) {
            throw ValidationException::withMessages([$field => "No es el archivo {$file->value} del SII: le falta la columna ".implode(', ', array_slice($missing, 0, 3)).'.']);
        }

        return $reader;
    }

    /**
     * @param  list<string>  $columns
     * @return Generator<list<string|int|null>>
     */
    private function rows(SiiCsvReader $reader, array $columns, OfferUpload $upload): Generator
    {
        foreach ($reader->rows($columns) as $line => $row) {
            yield [$upload->id, $line, ...array_map(fn (string $column): ?string => $row[$column] ?? null, $columns)];
        }
    }

    /**
     * Un renglón que no se puede leer detiene la subida: la oferta quedaría incompleta sin que nadie lo note.
     *
     * @throws ValidationException
     */
    private function assertReadable(SiiCsvReader $reader, string $field): void
    {
        if ($reader->malformed() !== []) {
            throw ValidationException::withMessages([$field => 'No se pudieron leer '.count($reader->malformed()).' renglones; el primero es el '.$reader->malformed()[0].'.']);
        }
    }
}
