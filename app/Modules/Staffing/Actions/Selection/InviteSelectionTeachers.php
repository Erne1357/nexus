<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Staffing\Models\Selection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SEL-13 (confirmado el 24 de noviembre de 2026): al publicar la selección, invita a activar su acceso a cada docente
 * de la cola que no lo tiene ni tiene una invitación vigente (InviteTeacherAccess::forSelection: al institucional si su
 * departamento ya validó el catálogo de docentes, AC-09; si no, al personal). SEL-27: no a quien carga el jefe
 * (SelectionEntry::isLoadedByHead; con elección previa sí se le invita, porque confirma sus horas), que no entra a Nexus;
 * a ese lo invita el admin a mano desde el monitor. El correo sale de la cola después del
 * commit de cada invitación (AccessInvitation). Una que no se puede mandar, por una regla o por un error inesperado (que
 * se reporta), no detiene a las demás.
 *
 * Deja una entrada `selection_teachers_invited` sobre la selección con cuántas mandó, cuántos ya tenían acceso o una
 * invitación vigente, cuántos no tienen correo y el motivo de cada RFC que no se pudo invitar. El monitor del admin
 * muestra el estado de cada uno (SelectionMonitorQuery). Lo corre InviteSelectionTeachersJob.
 *
 * CE-03: con su envío `staffing.selection_invitation` apagado no invita a nadie, ni marca a nadie como invitado, y lo
 * deja dicho en su propia entrada `selection_teachers_not_invited` (con `dispatch_off`, para que no se lea como «invitados»): el admin invita a cada uno desde el monitor. Al encenderlo no se
 * reenvía nada (supuesto por confirmar, 1.160).
 */
final class InviteSelectionTeachers
{
    /** El motivo en la bitácora de una invitación que falló por algo que no es de las reglas. */
    public const string UNEXPECTED = 'No se pudo invitar por un error inesperado; ya quedó reportado.';

    /** El envío de esta invitación (CE-03). */
    public const string DISPATCH = 'staffing.selection_invitation';

    public function __construct(private readonly InviteTeacherAccess $invite, private readonly MailDispatchRegistry $dispatches) {}

    /**
     * @return array{invited: int, skipped: int, without_email: int, failed: array<string, string>}
     */
    public function handle(Selection $selection, ?User $actor = null): array
    {
        $result = ['invited' => 0, 'skipped' => 0, 'without_email' => 0, 'failed' => []];

        if (! MailDispatches::enabled(self::DISPATCH)) {
            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_teachers_not_invited')
                ->withProperties([...$result, 'dispatch_off' => true])
                ->log("No invitó a la cola a activar su acceso: el envío «{$this->dispatches->get(self::DISPATCH)->name}» está apagado en Correos y colas");

            return $result;
        }

        foreach ($selection->entries()->whereNotNull('teacher_id')->with('teacher')->orderBy('position')->get()->reject->isLoadedByHead() as $entry) {
            if ($entry->teacher === null) {
                continue;
            }

            try {
                $this->invite->forSelection($entry->teacher, $actor) === null ? $result['skipped']++ : $result['invited']++;
            } catch (ValidationException $exception) {
                $reason = (string) collect($exception->errors())->flatten()->first();

                match ($reason) {
                    InviteTeacherAccess::HAS_ACCESS => $result['skipped']++,
                    InviteTeacherAccess::NO_EMAIL => $result['without_email']++,
                    default => $result['failed'][$entry->teacher->rfc] = $reason,
                };
            } catch (Throwable $exception) {
                // Una falla que no es de las reglas no detiene a los demás: se reporta y queda en la bitácora con su RFC.
                report($exception);
                $result['failed'][$entry->teacher->rfc] = self::UNEXPECTED;
            }
        }

        activity()
            ->performedOn($selection)
            ->causedBy($actor)
            ->event('selection_teachers_invited')
            ->withProperties($result)
            ->log('Invitó a '.($result['invited'] === 1 ? '1 docente' : "{$result['invited']} docentes").' de la cola a activar su acceso'
                .($result['without_email'] > 0 ? "; {$result['without_email']} sin correo" : '')
                .($result['failed'] !== [] ? '; '.count($result['failed']).' no se pudieron invitar' : ''));

        return $result;
    }
}
