<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Staffing\Enums\StaffingPermission;
use Illuminate\Support\Facades\Gate;

/**
 * La franja de «Validar la carga» del departamento (tarea 1.130): cómo va el cierre de la carga y los enlaces a las
 * pantallas donde el jefe enfocado (MN-09) la cierra y la sigue, que su menú no trae. La cuenta de lo que falta es la
 * de «Cierre de la carga» (LoadClosingQuery::of) y solo se calcula para quien puede cerrar la carga: corre el
 * validador, así que la franja la pide en diferido y no la repite en cada petición de la página.
 *
 * Cada enlace sale solo con el permiso que pide su pantalla; «Orden de selección», además, solo con la condición con
 * la que el menú la ofrece (la entrada de Staffing, sin el enfoque del jefe: la franja existe para él).
 */
final class ClosingStripQuery
{
    /** Estados en los que la carga ya tiene grupos que cerrar o publicar. */
    private const array WITH_GROUPS = [LoadStatus::Staffing, LoadStatus::Adjusting, LoadStatus::Closed, LoadStatus::Approved, LoadStatus::Published, LoadStatus::Reanalysis];

    public function __construct(
        private readonly LoadClosingQuery $closing,
        private readonly Navigation $navigation,
    ) {}

    /**
     * @return array{summary: ?array{text: string, ready: bool}, note: ?string, links: list<array{label: string, route: string, icon: string}>}|null null si la carga aún no tiene grupos
     */
    public function of(Actor $actor, AcademicLoad $load): ?array
    {
        if (! in_array($load->status, self::WITH_GROUPS, true)) {
            return null;
        }

        $links = [];

        if ($actor->allowsAny(AcademicLoadPermission::LoadClose)) {
            $links[] = ['label' => 'Cierre de la carga', 'route' => 'staffing.closing', 'icon' => 'o-lock-closed'];
        }

        if ($actor->allowsAny(StaffingPermission::TeacherLoadView)) {
            $links[] = ['label' => 'Carga por docente', 'route' => 'staffing.teacher-loads', 'icon' => 'o-user-group'];
        }

        if ($this->selectionOnScreen($actor)) {
            $links[] = ['label' => 'Orden de selección', 'route' => 'staffing.offer', 'icon' => 'o-queue-list'];
        }

        $published = $load->status === LoadStatus::Published;

        if (in_array($load->status, [LoadStatus::Published, LoadStatus::Reanalysis], true)
            && ($actor->allowsAny(AcademicLoadPermission::LoadView) || $actor->allowsAny(AcademicLoadPermission::ProposalView))) {
            $links[] = ['label' => 'Re-análisis de la carga', 'route' => 'scheduling.reanalysis', 'icon' => 'o-arrow-path'];
        }

        return [
            'summary' => $published ? null : $this->summary($load),
            'note' => $published && $actor->allowsAny(AcademicLoadPermission::LoadClose) ? 'La carga está publicada. Para cambiarla, Subdirección la reabre o usted inicia un re-análisis.' : null,
            'links' => $links,
        ];
    }

    /**
     * La cuenta de «Cierre de la carga», solo para quien la puede cerrar (la misma ability de esa pantalla).
     *
     * @return array{text: string, ready: bool}|null
     */
    private function summary(AcademicLoad $load): ?array
    {
        if (! in_array($load->status, [LoadStatus::Staffing, LoadStatus::Reanalysis], true) || ! Gate::allows('close', $load)) {
            return null;
        }

        $closing = $this->closing->of($load->loadMissing(['modality', 'department', 'term']));

        return $closing->isReady()
            ? ['text' => 'Lista para cerrar', 'ready' => true]
            : ['text' => $closing->missingLabel().' para cerrar', 'ready' => false];
    }

    /**
     * Con la condición del menú para «Orden de selección» (navigation() de Staffing), sin el filtro del enfoque del jefe.
     */
    private function selectionOnScreen(Actor $actor): bool
    {
        foreach ($this->navigation->items() as $item) {
            if ($item->label === 'Orden de selección' && $item->route === 'staffing.offer') {
                return ($item->visible === null || ($item->visible)($actor)) && ($item->whyUnavailable === null || ($item->whyUnavailable)($actor) === null);
            }
        }

        return false;
    }
}
