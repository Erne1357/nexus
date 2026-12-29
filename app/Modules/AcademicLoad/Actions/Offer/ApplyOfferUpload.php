<?php

namespace App\Modules\AcademicLoad\Actions\Offer;

use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aplica una subida revisada a la oferta del periodo con `sp.sii_offer_apply` (tarea 1.231, ADR-0044), en una transacción, y
 * deja la bitácora de la corrida. El procedimiento la revisa otra vez y se niega si ya no procede; su motivo llega como
 * error de validación.
 */
final class ApplyOfferUpload
{
    /** El SQLSTATE con que los procedimientos rechazan algo que la persona puede resolver. */
    private const string REJECTED = 'NX001';

    /**
     * @throws ValidationException
     */
    public function handle(OfferUpload $upload, User $actor, bool $confirmRemovals = false): void
    {
        try {
            DB::transaction(function () use ($upload, $actor, $confirmRemovals): void {
                DB::select('select sp.sii_offer_apply(?, ?)', [$upload->id, $confirmRemovals]);
                $upload->refresh()->update(['applied_by' => $actor->id]);
                $changes = $upload->summary['changes'];

                activity()
                    ->performedOn($upload)
                    ->causedBy($actor)
                    ->event('offer_upload_applied')
                    ->withProperties([
                        'groups_sha256' => $upload->groups_sha256,
                        'sessions_sha256' => $upload->sessions_sha256,
                        'groups' => $upload->summary['counts']['groups'],
                        'added' => $changes['added'],
                        'removed' => $changes['removed'],
                        'schedule' => $changes['schedule'],
                        'teacher' => $changes['teacher'],
                    ])
                    ->log("Aplicó la oferta académica del SII: {$upload->summary['counts']['groups']} grupos, {$changes['added']} nuevos y {$changes['removed']} quitados");
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== self::REJECTED) {
                throw $e;
            }

            throw ValidationException::withMessages(['upload' => self::reason($e)]);
        }
    }

    /** «ERROR:  motivo» en la primera línea del mensaje de PostgreSQL. */
    private static function reason(QueryException $e): string
    {
        return trim((string) preg_replace('/^.*?ERROR:\s*/', '', strtok((string) ($e->errorInfo[2] ?? ''), "\n") ?: ''));
    }
}
