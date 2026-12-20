<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\CurrentLoadMoment;
use App\Modules\Core\Authorization\ScopeLabels;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\ScopeKind;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Navigation\PositionMenu;
use App\Modules\Core\Position\PendingWork;
use App\Modules\Core\Position\PositionPanels;
use App\Modules\Core\Position\ProgressMetric;
use Illuminate\Support\Collection;

/**
 * Lo que pinta el tablero de «Mi puesto» para un puesto que no es docente ni alumno (MN-12): encabezado, avance, lo que le
 * toca hoy, equipo y avisos. Core no conoce las pantallas de nadie: los pendientes y los medidores los dan los módulos
 * (PositionPanels) y la etapa de la carga, CurrentLoadMoment. Una caja sin datos no se pinta (el que consume omite la
 * clave vacía). Sin estado entre peticiones (Octane).
 */
final class PositionBoardQuery
{
    /** Valores de Role, en el orden del equipo: no se decide por puesto con `Role::` fuera de Authorization (ADR-0018). */
    private const array TEAM_ROLES = ['jefe_departamento', 'jefe_proyecto_docente', 'coordinador'];

    private const int NOTICES = 3;

    public function __construct(
        private readonly PositionPanels $panels,
        private readonly CurrentLoadMoment $moment,
        private readonly PositionMenu $menu,
        private readonly NotificationQuery $notifications,
        private readonly RoleSummaryQuery $summaries,
        private readonly ScopeLabels $labels,
    ) {}

    /**
     * El `subtitle` es «<puesto> · <unidad> · <periodo de carga>, en <estado>», sin «, en …» si no hay etapa y sin el
     * periodo si no hay periodo de carga. `team` va vacío con alcance de institución (MN-12).
     *
     * @return array{title: string, subtitle: string, progressTitle: ?string, progress: list<ProgressMetric>, pending: list<PendingWork>, team: list<array{userId: string, name: string, role: string}>, notices: Collection<int, array<string, mixed>>}
     */
    public function for(Actor $context): array
    {
        $role = $context->activeRole();
        $scope = $this->menu->scopeKind($context);
        $summary = $role === null ? '' : ($this->summaries->forHeldRoles($context)[$role->value] ?? $role->label());
        [$position, $unit] = array_pad(explode(' · ', $summary, 2), 2, null);
        $progress = $this->panels->progressFor($context);

        return [
            'title' => 'Mi puesto',
            'subtitle' => $this->subtitle($context, $position, $scope === ScopeKind::Institution ? 'Institución' : $unit),
            'progressTitle' => $progress === [] ? null : ($scope === ScopeKind::Institution ? 'Avance de la institución' : 'Avance de '.$this->unitName($unit)),
            'progress' => $progress,
            'pending' => $this->panels->pendingFor($context),
            'team' => $scope === ScopeKind::Institution ? [] : $this->team($context),
            'notices' => $context->user() === null ? collect() : $this->notifications->recent($context->user(), self::NOTICES),
        ];
    }

    private function subtitle(Actor $context, ?string $position, ?string $unit): string
    {
        $moment = $this->moment->of($context);
        $term = $context->loadTerm();
        $period = $term === null ? null : $term->name.($moment === null || $moment->statusLabels === [] ? '' : ', en '.mb_strtolower(implode(' y ', $moment->statusLabels)));

        return implode(' · ', array_filter([$position, $unit, $period], fn (?string $part): bool => $part !== null && $part !== ''));
    }

    /**
     * «Sistemas y Computación (C2)» → «Sistemas y Computación»: el alcance entre paréntesis no es parte del nombre.
     */
    private function unitName(?string $unit): string
    {
        return $unit === null ? 'tu unidad' : trim((string) preg_replace('/\s*\([^()]*\)\s*$/u', '', $unit));
    }

    /**
     * Los demás con un nombramiento vigente de jefe, JPD o coordinador en la unidad del puesto activo; para el coordinador,
     * solo el jefe y la JPD de la unidad de su carrera (su departamento). Los de otro departamento no salen.
     *
     * @return list<array{userId: string, name: string, role: string}>
     */
    private function team(Actor $context): array
    {
        $role = $context->activeRole();
        $user = $context->user();

        if ($role === null || $user === null) {
            return [];
        }

        $held = $context->heldScopes($role);
        $careerIds = $held->pluck('career_id')->filter()->unique()->values()->all();
        // Core no conoce las carreras (ScopeLabels): la unidad de una carrera es su departamento, el mismo id que su unidad del organigrama.
        $unitIds = $held->pluck('org_unit_id')
            ->merge(array_values($this->labels->careerDepartments($careerIds)))
            ->filter()->unique()->values()->all();

        if ($unitIds === []) {
            return [];
        }

        $unitCareers = $this->labels->departmentCareers($unitIds);
        // Un puesto de carrera (el coordinador) ve a la jefatura de su departamento, no a los otros coordinadores (MN-12).
        $teamRoles = $careerIds !== [] ? array_slice(self::TEAM_ROLES, 0, 2) : self::TEAM_ROLES;

        return RoleAssignment::query()
            ->current()
            ->with('user')
            ->whereIn('role', $teamRoles)
            ->where('user_id', '!=', $user->getKey())
            ->where(fn ($query) => $query->whereIn('org_unit_id', $unitIds)->orWhereIn('career_id', $unitCareers))
            ->get()
            ->filter(fn (RoleAssignment $assignment): bool => $assignment->user !== null)
            ->unique(fn (RoleAssignment $assignment): string => $assignment->user_id.'|'.$assignment->role->value)
            ->sortBy(fn (RoleAssignment $assignment): array => [array_search($assignment->role->value, self::TEAM_ROLES, true), $assignment->user->name])
            ->map(fn (RoleAssignment $assignment): array => ['userId' => $assignment->user_id, 'name' => $assignment->user->name, 'role' => $assignment->role->label()])
            ->values()
            ->all();
    }
}
