<?php

namespace App\Modules\Scheduling\Validation;

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Validation\State\StateGroup;
use App\Modules\Scheduling\Validation\State\StateQuota;
use App\Modules\Scheduling\Validation\State\StateRoom;
use App\Modules\Scheduling\Validation\State\StateRoomBlock;
use App\Modules\Scheduling\Validation\State\StateRoomLoan;
use App\Modules\Scheduling\Validation\State\StateSession;
use App\Modules\Scheduling\Validation\State\StateSubject;
use App\Modules\Scheduling\Validation\State\StateTeacher;
use LogicException;

/**
 * Foto en memoria de lo que el validador revisa en un periodo (tarea 3.2): los grupos y sesiones de la modalidad que se
 * valida, de todos sus campus (M1), más los grupos con docente de otras modalidades del periodo (HC-01 cruza campus y
 * modalidades) y los que usan salón, y las materias, salones, docentes, bloqueos, cupos, préstamos, perfiles de las
 * modalidades, carreras ofrecidas y planes en uso (CV20) que las reglas consultan. Cada regla lee el perfil de la modalidad
 * del grupo (profile()). Las reglas son puras: leen esta foto y nunca la base, así que se prueban sin base y el editor puede
 * preguntar «¿y si…?» sin escribir (withSession(), withTeacher()). La arma ScheduleStateQuery o, en las pruebas,
 * ScheduleStateBuilder. Inmutable: los with…() devuelven otra foto.
 *
 * Cada grupo activo cuenta para el alumno tipo (HC-03) en su modalidad, campus, plan y semestre. La foto que se arma
 * del contrato del motor (Solver, tarea 6.5) dice en cuáles cuenta cada grupo, porque ahí las cohortes las decide
 * quien armó la entrada: un tronco común puede contar en el semestre de dos planes, y un grupo sin cohorte no cuenta en
 * ninguno (la entrada no trae los otros grupos de su materia, así que parecería el único).
 */
final class ScheduleState
{
    /** @var array<string, list<StateSession>> */
    private array $byTeacher = [];

    /** @var array<string, list<StateSession>> */
    private array $byRoom = [];

    /** @var array<string, list<StateGroup>> */
    private array $bySemester = [];

    /**
     * @param  array<string, StateGroup>  $groups  por id
     * @param  array<string, list<StateSession>>  $sessions  por grupo
     * @param  array<string, StateSubject>  $subjects  por id
     * @param  array<string, StateRoom>  $rooms  por id
     * @param  array<string, StateTeacher>  $teachers  por id
     * @param  array<string, list<StateRoomBlock>>  $blocks  por salón
     * @param  array<string, list<StateQuota>>  $quotas  por grupo
     * @param  array<string, list<StateRoomLoan>>  $loans  por grupo
     * @param  array<string, ModalityProfile>  $profiles  por modalidad
     * @param  array<string, true>  $offerings  llaves «carrera|campus» de las carreras ofrecidas
     * @param  array<string, true>  $activePlans  ids de los planes en uso (CV20)
     * @param  array<string, mixed>  $settings  parámetros (`staffing.extra_hours_tolerance`…)
     * @param  array<string, string>  $campusCodes  clave de cada campus, por id (para los mensajes)
     * @param  array<string, list<array{string, string, string, int}>>  $typicalStudentSemesters  por grupo, los [modalidad, campus, plan, semestre] del alumno tipo en que cuenta, si no es solo el suyo
     * @param  array<string, string>  $loadIds  id de la carga por «modalidad|departamento que imparte» (M1)
     * @param  array<string, RuleConfig>  $loadConfigs  configuración congelada de las cargas publicadas, por id de carga (RC-05)
     * @param  RuleConfig|null  $liveConfig  la configuración viva; sin ella, la de fábrica
     */
    public function __construct(
        public readonly string $termId,
        private array $groups = [],
        private array $sessions = [],
        private readonly array $subjects = [],
        private readonly array $rooms = [],
        private array $teachers = [],
        private readonly array $blocks = [],
        private readonly array $quotas = [],
        private readonly array $loans = [],
        private readonly array $profiles = [],
        private readonly array $offerings = [],
        private readonly array $activePlans = [],
        private readonly array $settings = [],
        private readonly array $campusCodes = [],
        private readonly array $typicalStudentSemesters = [],
        private readonly array $loadIds = [],
        private readonly array $loadConfigs = [],
        private readonly ?RuleConfig $liveConfig = null,
    ) {
        foreach ($this->groups as $group) {
            if (! $group->isActive) {
                continue;
            }

            foreach ($this->typicalStudentSemestersOf($group) as [$modalityId, $campusId, $studyPlanId, $semester]) {
                $this->bySemester[self::semesterKey($modalityId, $campusId, $studyPlanId, $semester)][] = $group;
            }

            foreach ($this->sessions[$group->id] ?? [] as $session) {
                if ($group->teacherId !== null) {
                    $this->byTeacher[$group->teacherId][] = $session;
                }

                if ($session->roomId !== null) {
                    $this->byRoom[$session->roomId][] = $session;
                }
            }
        }
    }

    /**
     * @return array<string, StateGroup>
     */
    public function groups(): array
    {
        return $this->groups;
    }

    public function group(string $id): ?StateGroup
    {
        return $this->groups[$id] ?? null;
    }

    /**
     * El grupo, o un error si la foto no lo trae: una regla que lo pide sin que esté es un error de quien la armó.
     */
    public function groupOrFail(string $id): StateGroup
    {
        return $this->groups[$id] ?? throw new LogicException("El estado del validador no trae el grupo {$id}.");
    }

    /**
     * Las sesiones de un grupo, aunque esté cancelado.
     *
     * @return list<StateSession>
     */
    public function sessionsOf(string $groupId): array
    {
        return $this->sessions[$groupId] ?? [];
    }

    /**
     * Las sesiones de los grupos activos de un docente, en cualquier campus del periodo.
     *
     * @return list<StateSession>
     */
    public function teacherSessions(string $teacherId): array
    {
        return $this->byTeacher[$teacherId] ?? [];
    }

    /**
     * Las sesiones de los grupos activos en un salón.
     *
     * @return list<StateSession>
     */
    public function roomSessions(string $roomId): array
    {
        return $this->byRoom[$roomId] ?? [];
    }

    /**
     * Los grupos activos de un plan y semestre reticular de una modalidad en un campus (HC-03): el alumno tipo es de un
     * campus (MS10), así que los grupos de otro campus de la misma carga no cuentan. Con los semestres del alumno tipo
     * que trae la foto, los grupos que cuentan en ese semestre.
     *
     * @return list<StateGroup>
     */
    public function groupsOfSemester(string $modalityId, string $campusId, string $studyPlanId, int $semester): array
    {
        return $this->bySemester[self::semesterKey($modalityId, $campusId, $studyPlanId, $semester)] ?? [];
    }

    /**
     * Los [modalidad, campus, plan, semestre] del alumno tipo en que cuenta el grupo (HC-03): el suyo, o los que dice la
     * foto.
     *
     * @return list<array{string, string, string, int}>
     */
    public function typicalStudentSemestersOf(StateGroup $group): array
    {
        return $this->typicalStudentSemesters[$group->id] ?? [[$group->modalityId, $group->campusId, $group->studyPlanId, $group->semester]];
    }

    /**
     * Los planes y semestres con grupos activos de una modalidad en un campus, como [plan, semestre].
     *
     * @return list<array{string, int}>
     */
    public function semestersOf(string $modalityId, string $campusId): array
    {
        $semesters = [];

        foreach (array_keys($this->bySemester) as $key) {
            [$modality, $campus, $plan, $semester] = explode('|', $key);

            if ($modality === $modalityId && $campus === $campusId) {
                $semesters[] = [$plan, (int) $semester];
            }
        }

        return $semesters;
    }

    /**
     * Cómo se nombra un grupo en un mensaje: «Cálculo Diferencial, grupo D».
     */
    public function labelOf(string $groupId): string
    {
        $group = $this->groupOrFail($groupId);
        $subject = $this->subject($group->subjectId);

        return ($subject?->name ?? 'La materia').', grupo '.$group->code;
    }

    public function subject(string $id): ?StateSubject
    {
        return $this->subjects[$id] ?? null;
    }

    public function room(string $id): ?StateRoom
    {
        return $this->rooms[$id] ?? null;
    }

    /**
     * Los salones que trae la foto, por id: los de los campus de la modalidad y los que usan sus sesiones.
     *
     * @return array<string, StateRoom>
     */
    public function rooms(): array
    {
        return $this->rooms;
    }

    public function teacher(string $id): ?StateTeacher
    {
        return $this->teachers[$id] ?? null;
    }

    /**
     * @return list<StateRoomBlock>
     */
    public function blocksOf(string $roomId): array
    {
        return $this->blocks[$roomId] ?? [];
    }

    /**
     * @return list<StateQuota>
     */
    public function quotasOf(string $groupId): array
    {
        return $this->quotas[$groupId] ?? [];
    }

    /**
     * Los préstamos vivos (aceptados o propuestos) de un grupo.
     *
     * @return list<StateRoomLoan>
     */
    public function loansOf(string $groupId): array
    {
        return $this->loans[$groupId] ?? [];
    }

    /**
     * El perfil de flujo de la modalidad; sin perfil cargado, el de omisión (presencial).
     */
    public function profile(string $modalityId): ModalityProfile
    {
        return $this->profiles[$modalityId] ?? ModalityProfile::fromArray([]);
    }

    public function isOffered(string $careerId, string $campusId): bool
    {
        return isset($this->offerings["{$careerId}|{$campusId}"]);
    }

    public function isPlanActive(string $studyPlanId): bool
    {
        return isset($this->activePlans[$studyPlanId]);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /**
     * RC-05: la configuración de choques de una carga. Una publicada con foto usa la congelada (si se publicó antes de
     * la función, la foto es la de fábrica, S9); una reabierta, en re-análisis o sin publicar, y `null`, la viva (C12).
     */
    public function ruleConfigFor(?string $loadId): RuleConfig
    {
        if ($loadId !== null && isset($this->loadConfigs[$loadId])) {
            return $this->loadConfigs[$loadId];
        }

        return $this->liveConfig ?? RuleConfig::factory();
    }

    /**
     * Alguna configuración de la foto (la viva o una congelada) deja la regla encendida; si no, nadie la necesita.
     */
    public function anyOn(string $rule): bool
    {
        foreach ([$this->liveConfig ?? RuleConfig::factory(), ...array_values($this->loadConfigs)] as $config) {
            if ($config->isOn($rule)) {
                return true;
            }

            foreach ($config->snapshot()['departments'] as $rules) {
                if (isset($rules[$rule]) && $rules[$rule] !== RuleState::Off->value) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * La carga del grupo: la del departamento que lo imparte en su modalidad (M1); `null` si no hay carga.
     */
    public function loadIdOf(string $groupId): ?string
    {
        $group = $this->group($groupId);

        return $group === null ? null : ($this->loadIds["{$group->modalityId}|{$group->departmentId}"] ?? null);
    }

    /**
     * El grupo es de una carga publicada: usa la foto congelada de su configuración.
     */
    public function isFrozen(string $groupId): bool
    {
        $loadId = $this->loadIdOf($groupId);

        return $loadId !== null && isset($this->loadConfigs[$loadId]);
    }

    public function configFor(string $groupId): RuleConfig
    {
        return $this->ruleConfigFor($this->loadIdOf($groupId));
    }

    /**
     * RC-02 (C5 y S8): el estado de una regla para un conjunto de grupos. Toma el más estricto entre la configuración de
     * la carga de cada grupo, vista con los departamentos que imparten todos los grupos más los extra (p. ej. el dueño
     * del salón).
     *
     * @param  list<string>  $groupIds
     * @param  list<string>  $extraDepartmentIds
     */
    public function ruleStateForGroups(string $rule, array $groupIds, array $extraDepartmentIds = []): RuleState
    {
        $groups = array_values(array_filter(array_map(fn (string $id): ?StateGroup => $this->group($id), $groupIds)));
        $departments = array_values(array_unique([...array_map(fn (StateGroup $group): string => $group->departmentId, $groups), ...$extraDepartmentIds]));

        if ($groups === []) {
            return $this->ruleConfigFor(null)->stateFor($rule, $departments);
        }

        return RuleState::strictest(...array_map(
            fn (StateGroup $group): RuleState => $this->configFor($group->id)->stateFor($rule, $departments),
            $groups,
        ));
    }

    public function ruleStateOf(string $rule, StateGroup ...$groups): RuleState
    {
        return $this->ruleStateForGroups($rule, array_map(fn (StateGroup $group): string => $group->id, $groups));
    }

    /**
     * La clave del campus para los mensajes; sin clave cargada, su id.
     */
    public function campusCode(string $campusId): string
    {
        return $this->campusCodes[$campusId] ?? $campusId;
    }

    /**
     * La foto si la candidata quedara en el grupo: reemplaza la sesión que mueve, o se agrega.
     */
    public function withSession(string $groupId, SessionCandidate $candidate): self
    {
        $this->groupOrFail($groupId);

        $sessions = array_values(array_filter(
            $this->sessionsOf($groupId),
            fn (StateSession $session): bool => $candidate->replacesSessionId === null || $session->id !== $candidate->replacesSessionId,
        ));

        $sessions[] = new StateSession(
            $candidate->replacesSessionId,
            $groupId,
            $candidate->day,
            Minutes::of($candidate->startsAt),
            Minutes::of($candidate->endsAt),
            $candidate->roomId,
            $candidate->kind,
        );

        return $this->patched($groupId, $this->groupOrFail($groupId), $sessions);
    }

    /**
     * La foto si las sesiones del grupo fueran exactamente estas: reemplaza todas las que tiene (las que no aparecen
     * se quitan). El id de cada sesión de la foto es su `replacesSessionId` (la sesión que sigue siendo la misma, para
     * que las violaciones la señalen igual que antes) o, sin él, ninguno.
     *
     * @param  list<SessionCandidate>  $candidates
     */
    public function withSessions(string $groupId, array $candidates): self
    {
        $group = $this->groupOrFail($groupId);

        return $this->patched($groupId, $group, array_map(fn (SessionCandidate $candidate): StateSession => new StateSession(
            $candidate->replacesSessionId,
            $groupId,
            $candidate->day,
            Minutes::of($candidate->startsAt),
            Minutes::of($candidate->endsAt),
            $candidate->roomId,
            $candidate->kind,
        ), array_values($candidates)));
    }

    /**
     * La foto si el grupo tuviera otro docente (o ninguno).
     */
    public function withTeacher(string $groupId, ?string $teacherId): self
    {
        $group = $this->groupOrFail($groupId);

        return $this->patched($groupId, $group->withTeacher($teacherId), $this->sessionsOf($groupId));
    }

    /**
     * La foto con más docentes: los que no traía, o con datos más nuevos.
     *
     * @param  iterable<StateTeacher>  $teachers
     */
    public function withTeachers(iterable $teachers): self
    {
        $merged = $this->teachers;

        foreach ($teachers as $teacher) {
            $merged[$teacher->id] = $teacher;
        }

        $copy = clone $this;
        $copy->teachers = $merged;

        return $copy;
    }

    /**
     * Otra foto con un grupo cambiado (otro docente u otras sesiones): copia los índices y solo cambia las entradas de
     * ese grupo, en lugar de reconstruirlos todos (el editor pregunta por decenas de celdas seguidas).
     *
     * @param  list<StateSession>  $sessions
     */
    private function patched(string $groupId, StateGroup $group, array $sessions): self
    {
        $before = $this->groupOrFail($groupId);
        $copy = clone $this;

        if ($before->isActive) {
            foreach ($this->sessionsOf($groupId) as $session) {
                if ($before->teacherId !== null) {
                    $copy->byTeacher[$before->teacherId] = self::without($copy->byTeacher[$before->teacherId] ?? [], $groupId);
                }

                if ($session->roomId !== null) {
                    $copy->byRoom[$session->roomId] = self::without($copy->byRoom[$session->roomId] ?? [], $groupId);
                }
            }
        }

        $copy->groups[$groupId] = $group;
        $copy->sessions[$groupId] = $sessions;

        if ($group->isActive) {
            foreach ($sessions as $session) {
                if ($group->teacherId !== null) {
                    $copy->byTeacher[$group->teacherId][] = $session;
                }

                if ($session->roomId !== null) {
                    $copy->byRoom[$session->roomId][] = $session;
                }
            }
        }

        return $copy;
    }

    /**
     * @param  list<StateSession>  $sessions
     * @return list<StateSession>
     */
    private static function without(array $sessions, string $groupId): array
    {
        return array_values(array_filter($sessions, fn (StateSession $session): bool => $session->groupId !== $groupId));
    }

    private static function semesterKey(string $modalityId, string $campusId, string $studyPlanId, int $semester): string
    {
        return "{$modalityId}|{$campusId}|{$studyPlanId}|{$semester}";
    }
}
