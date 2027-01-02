<?php

namespace App\Modules\CatalogValidation\Actions;

use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\TeacherRequest;
use App\Modules\CatalogValidation\Enums\TeacherRequestReason;
use App\Modules\CatalogValidation\Events\CatalogReviewFlagged;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewFlag;
use App\Modules\CatalogValidation\Notifications\TeacherChangeNotice;
use App\Modules\CatalogValidation\Queries\TeacherRequestRecipients;
use App\Modules\CatalogValidation\Rules\CatalogReviewRules;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * El jefe pide a Recursos Humanos la baja de un docente o una plaza que falta (CV26, confirmado el 30 de diciembre de
 * 2026): no cambia al docente; guarda una observación con la solicitud. Quién puede lo decide CatalogReviewPolicy::flag
 * antes de llamarla.
 *
 * En una transacción relee la revisión con bloqueo, exige que sea la de docentes, que no esté validada, que el docente
 * sea suyo y esté activo y que no haya otra solicitud igual abierta; guarda la observación y su bitácora, pasa la
 * revisión a en revisión (CV-S4), deja al docente revisado (supuesto por confirmar: así el jefe valida sin esperar) y
 * avisa a la bandeja de Recursos Humanos.
 */
final class RequestTeacherChange
{
    public function __construct(
        private readonly CatalogReviewRules $rules,
        private readonly StartReview $startReview,
        private readonly MarkRecordsReviewed $markRecords,
        private readonly TeacherRequestRecipients $recipients,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(CatalogReview $review, Teacher $teacher, TeacherRequest $request, ?TeacherRequestReason $reason, ?string $comment, User $actor, bool $notify = true): CatalogReviewFlag
    {
        $comment = $comment === null || trim($comment) === '' ? null : trim($comment);
        $reason = $request === TeacherRequest::Discharge ? $reason : null;

        if ($request === TeacherRequest::Discharge && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Elija el motivo.']);
        }

        if ($comment === null && ($request === TeacherRequest::MissingPosition || $reason === TeacherRequestReason::Other)) {
            throw ValidationException::withMessages(['comment' => $request === TeacherRequest::MissingPosition ? 'Escriba qué plaza falta.' : 'Escriba el motivo.']);
        }

        return DB::transaction(function () use ($review, $teacher, $request, $reason, $comment, $actor, $notify): CatalogReviewFlag {
            $review->setRawAttributes($review->newQuery()->lockForUpdate()->findOrFail($review->getKey())->getAttributes(), sync: true);

            if ($review->catalog !== Catalog::Teachers) {
                throw ValidationException::withMessages(['record' => 'Las solicitudes se hacen en la revisión de docentes.']);
            }

            $this->rules->ensureOpen($review);
            $this->rules->ensureContains($review, $teacher);
            $this->rules->ensureNoInactiveTeachers($review, [$teacher->getKey()]); // CV14

            $repeated = $review->flags()
                ->whereNull('resolved_at')
                ->where('flaggable_type', $teacher->getMorphClass())
                ->where('flaggable_id', $teacher->getKey())
                ->where('request', $request)
                ->exists();

            if ($repeated) {
                throw ValidationException::withMessages(['request' => 'Ya hay una solicitud igual abierta para este docente.']);
            }

            $created = $review->flags()->create([
                'flaggable_type' => $teacher->getMorphClass(),
                'flaggable_id' => $teacher->getKey(),
                'flag' => $request->flag(),
                'request' => $request,
                'request_reason' => $reason,
                'comment' => $comment,
                'flagged_by' => $actor->getKey(),
            ]);

            activity()
                ->performedOn($created)
                ->causedBy($actor)
                ->event(ActivityEvent::Created)
                ->withChanges(['attributes' => [
                    ...$created->only(['review_id', 'flaggable_type', 'flaggable_id', 'comment', 'flagged_by']),
                    'flag' => $request->flag()->value,
                    'request' => $request->value,
                    'request_reason' => $reason?->value,
                ]])
                ->log("Puso la observación «{$request->label()}» en {$review->title}");

            $this->startReview->handle($review, $actor);
            $this->markRecords->handle($review, [$teacher->getKey()], $actor);

            CatalogReviewFlagged::dispatch($created);
            if ($notify) {
                $this->notify($review, $teacher, $created, $actor);
            }

            return $created;
        });
    }

    /**
     * «Solicitar baja de N» (CV26): un solo aviso por todas las solicitudes que se enviaron, en lugar de uno por docente.
     * Con una sola, el aviso de siempre, con su ficha.
     *
     * @param  list<CatalogReviewFlag>  $flags  las que se crearon, con su docente
     */
    public function notifyMany(CatalogReview $review, array $flags, User $actor): void
    {
        if ($flags === []) {
            return;
        }

        if (count($flags) === 1) {
            $this->notify($review, $flags[0]->flaggable, $flags[0], $actor);

            return;
        }

        $first = $flags[0];
        $names = implode(', ', array_map(fn (CatalogReviewFlag $flag): string => (string) $flag->flaggable?->name, $flags));
        $body = 'Solicitud de baja de '.count($flags)." docentes de {$review->department?->name}: {$first->request_reason?->label()}. La pidió {$actor->name}. {$names}.";

        Notification::send($this->recipients->all(), new TeacherChangeNotice(
            'Solicitudes de baja',
            $first->comment === null ? $body : "{$body} {$first->comment}",
            null,
        ));
    }

    private function notify(CatalogReview $review, Teacher $teacher, CatalogReviewFlag $flag, User $actor): void
    {
        $who = "{$teacher->name} ({$review->department?->name})";
        $body = $flag->request === TeacherRequest::Discharge
            ? "Solicitud de baja de {$who}: {$flag->request_reason?->label()}. La pidió {$actor->name}."
            : "Falta una plaza de {$who}. La pidió {$actor->name}.";

        Notification::send($this->recipients->all(), new TeacherChangeNotice(
            $flag->label(),
            $flag->comment === null ? $body : "{$body} {$flag->comment}",
            $teacher->getKey(),
        ));
    }
}
