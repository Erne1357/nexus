<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadTeacherReview;
use Illuminate\Support\Facades\Gate;

/**
 * La franja de «Validar la carga» del departamento (tarea 1.130): cómo va el cierre de la carga y los enlaces a las
 * pantallas donde el jefe enfocado (MN-09) la cierra y la sigue, que su menú no trae. La cuenta de lo que falta es la
 * de «Cierre de la carga» (LoadClosingQuery::of) y solo se calcula para quien puede cerrar la carga: corre el
 * validador, así que la franja la pide en diferido y no la repite en cada petición de la página.
 *
 * Cada enlace sale solo con el permiso que pide su pantalla; «Orden de selección», además, solo con la condición con
 * la que el menú la ofrece (SelectionTimetableQuery, la misma función; sin el enfoque del jefe: la franja existe para él).
 * «Revisar por docente» (VC-07, tarea 1.131) abre «Carga por docente» en «Por revisar» y sale solo a quien puede marcar
 * la revisión de los docentes del departamento de la carga (LoadTeacherReviewPolicy::review); las dos abren el departamento
 * y la modalidad de la carga. Una pantalla de la carga que el menú le cierra (AcademicLoadVisibility::closesFor: su etapa,
 * MN-06, o la carga oculta, MN-05) tampoco sale aquí, para no llevar a un 403.
 */
final class ClosingStripQuery
{
    /** Estados en los que la carga ya tiene grupos que cerrar o publicar. */
    private const array WITH_GROUPS = [LoadStatus::Staffing, LoadStatus::Adjusting, LoadStatus::Closed, LoadStatus::Approved, LoadStatus::Published, LoadStatus::Reanalysis];

    public function __construct(
        private readonly LoadClosingQuery $closing,
        private readonly SelectionTimetableQuery $selection,
        private readonly AcademicLoadVisibility $visibility,
    ) {}

    /**
     * @return array{summary: ?array{text: string, ready: bool}, note: ?string, links: list<array{label: string, route: string, icon: string, query?: array<string, string>}>}|null null si la carga aún no tiene grupos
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

        if ($actor->allowsAny(StaffingPermission::TeacherLoadView) && $load->department !== null) {
            // Abre el departamento y la modalidad de esta carga, no los de omisión de la pantalla.
            $scope = ['depto' => $load->department->code, 'modalidad' => $load->modality->code];
            $links[] = ['label' => 'Carga por docente', 'route' => 'staffing.teacher-loads', 'icon' => 'o-user-group', 'query' => $scope];

            // VC-07: a quien marca la revisión de los docentes de este departamento, la misma pantalla en «Por revisar».
            if (Gate::allows('review', [LoadTeacherReview::class, $load->department, $load->modality])) {
                $links[] = ['label' => 'Revisar por docente', 'route' => 'staffing.teacher-loads', 'icon' => 'o-clipboard-document-check', 'query' => [...$scope, 'estado' => 'por-revisar']];
            }
        }

        if ($this->selection->isLinkFor($actor) && $this->selection->hasOneInViewFor($actor)) {
            $links[] = ['label' => 'Orden de selección', 'route' => 'staffing.offer', 'icon' => 'o-queue-list'];
        }

        $published = $load->status === LoadStatus::Published;

        if (in_array($load->status, [LoadStatus::Published, LoadStatus::Reanalysis], true)
            && ($actor->allowsAny(AcademicLoadPermission::LoadView) || $actor->allowsAny(AcademicLoadPermission::ProposalView))) {
            $links[] = ['label' => 'Re-análisis de la carga', 'route' => 'scheduling.reanalysis', 'icon' => 'o-arrow-path'];
        }

        return [
            'summary' => $published ? null : $this->summary($load),
            'note' => $published && $actor->allowsAny(AcademicLoadPermission::LoadClose) ? 'La carga está publicada. Para cambiarla hay dos salidas: que Subdirección la reabra o iniciar un re-análisis.' : null,
            // MN-05 y MN-06: sin las pantallas de la carga que el menú le cierra (etapa u ocultas); las demás rutas no se tocan.
            'links' => array_values(array_filter($links, fn (array $link): bool => ! AcademicLoadVisibility::isLoadRoute($link['route']) || ! $this->visibility->closesFor($actor, $link['route']))),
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
}
