"""Un verificador mínimo de los choques sobre una salida del contrato, en Python.

Revisa las sesiones propuestas de los grupos movibles contra la entrada con la definición del evaluador en PHP
(`Scheduling/Rules/Constraints/*` sobre `Solver/Evaluation/ContractState`), regla por regla y con el estado de cada una
(RC-01 y RC-02, `SolverInput.state_of`): Bloquea es una violación dura, Avisa un aviso cometido (`RuleWarning`, con el
mismo texto que la dura) y Apagado no reporta nada. Una entrada v1 no trae estados: `hard_rules` equivale a Bloquea.
Empalmes en minutos con intervalos medio abiertos, la ocupación de fuera de la corrida y de los grupos
fijos como contexto, y cada choque entre dos grupos una sola vez con los dos. Sirve para probar el modelo CP-SAT (7.5)
y los fixtures compartidos (7.10); la autoridad sigue siendo el evaluador en PHP, por el que pasarán también las
salidas de CP-SAT en la 7.10.

Es independiente del modelo: lee solo el contrato (`SolverInput` y las sesiones de `SolverOutput`) y no importa nada
de `app/model`, para que un error que el modelo y sus datos compartan (préstamos, alineación, horas del docente) no se
le escape.

Diferencias a propósito: HC-03 sigue la regla del contrato (dos grupos con una misma clave de cohorte no se empalman),
más estricta que la combinación del alumno tipo del evaluador, y toma el estado **por par**: el más estricto entre los
departamentos de los dos grupos del cruce (el modelo CP-SAT lo toma por cohorte, así que puede quedar más estricto que
este verificador, nunca más laxo); HC-01 y HC-02 son físicas y solo Bloquean (RC-03); en HC-04, con `outer_window`, lo
que cae fuera de la ventana exterior es siempre duro (C13, art. 157) aunque la regla esté apagada; HC-07 y HC-13 no se
pueden revisar con el contrato, como en el evaluador. Tampoco revisa la forma de la salida: una sesión sin salón, o
con uno que no está en `rooms`, se salta las reglas de salón (como en el evaluador, donde una sesión sin salón no
tiene dónde fallar); que cada sesión lleve un salón de su campus lo exigen las pruebas de fixtures, como
`SolverFixturesTest` en PHP.
"""

from collections import defaultdict
from dataclasses import dataclass, field

from app.contract.input import GroupInput, SessionKind, SolverInput, TimeSlot
from app.contract.output import HardViolation, ProposedSession, RuleWarning
from app.contract.rules import OuterWindow, RuleState


@dataclass(frozen=True)
class RuleViolations:
    """Lo que las sesiones rompen: las duras (Bloquea) y los avisos cometidos (Avisa)."""

    hard: list[HardViolation] = field(default_factory=list)
    warnings: list[RuleWarning] = field(default_factory=list)


class _Report:
    """Reparte cada hallazgo según el estado de su regla para la instancia (RC-01)."""

    def __init__(self) -> None:
        self.found = RuleViolations()

    def add(
        self,
        state: RuleState,
        rule: str,
        group_ids: list[str],
        message: str,
        room_id: str | None = None,
        teacher_id: str | None = None,
    ) -> None:
        if state is RuleState.BLOCKS:
            self.found.hard.append(
                HardViolation(rule=rule, group_ids=group_ids, room_id=room_id, teacher_id=teacher_id, message=message)
            )
        elif state is RuleState.WARNS:
            self.found.warnings.append(
                RuleWarning(rule=rule, group_ids=group_ids, room_id=room_id, teacher_id=teacher_id, message=message)
            )


@dataclass(frozen=True)
class _Busy:
    """Una sesión ocupando un recurso: de un grupo de la entrada (`group_id`) o de fuera de la corrida (`None`)."""

    group_id: str | None
    movable: bool
    day: int
    start: int
    end: int


def hard_violations(data: SolverInput, sessions: list[ProposedSession]) -> list[HardViolation]:
    """Solo las violaciones duras de `rule_violations` (las reglas en Bloquea)."""
    return rule_violations(data, sessions).hard


def rule_violations(data: SolverInput, sessions: list[ProposedSession]) -> RuleViolations:
    """Las duras y los avisos cometidos de las sesiones propuestas, según el estado de cada regla (RC-01, RC-02)."""
    report = _Report()
    departments = {group.id: group.department_id for group in data.groups}

    by_teacher: dict[str, list[_Busy]] = defaultdict(list)
    by_room: dict[str, list[_Busy]] = defaultdict(list)
    by_cohort: dict[str, list[_Busy]] = defaultdict(list)
    for teacher in data.teachers:
        by_teacher[teacher.id].extend(_Busy(None, False, slot.day, *_span(slot)) for slot in teacher.busy)
    for room in data.rooms:
        by_room[room.id].extend(_Busy(None, False, slot.day, *_span(slot)) for slot in room.busy)

    proposed: dict[str, list[ProposedSession]] = defaultdict(list)
    for session in sessions:
        proposed[session.group_id].append(session)
    for group in data.groups:
        for slot in proposed[group.id] if group.movable else group.fixed_sessions:
            busy = _Busy(group.id, group.movable, slot.day, _minutes(slot.starts_at), _minutes(slot.ends_at))
            if group.teacher_id is not None:
                by_teacher[group.teacher_id].append(busy)
            if slot.room_id is not None:
                by_room[slot.room_id].append(busy)
            for key in sorted(set(group.cohorts)):
                by_cohort[key].append(busy)

    physical = {rule: data.state_of(rule) is RuleState.BLOCKS for rule in ("HC-01", "HC-02")}
    if physical["HC-01"]:
        for teacher_id, busy in by_teacher.items():
            for ids, when in _overlapping(busy):
                report.add(RuleState.BLOCKS, "HC-01", ids, f"El docente ya da clase el {when}.", teacher_id=teacher_id)
    if physical["HC-02"]:
        for room_id, busy in by_room.items():
            for ids, when in _overlapping(busy):
                report.add(RuleState.BLOCKS, "HC-02", ids, f"El salón ya está ocupado el {when}.", room_id=room_id)
    for key, busy in by_cohort.items():
        for ids, when in _overlapping(busy):
            state = data.state_of("HC-03", [departments[group_id] for group_id in ids if group_id in departments])
            report.add(state, "HC-03", ids, f"Se empalma con su cohorte {key} el {when}.")

    for group in data.groups:
        if group.movable:
            _group_violations(data, report, group, proposed[group.id])
    _teacher_hours(data, report)

    return report.found


def _overlapping(busy: list[_Busy]) -> list[tuple[list[str], str]]:
    """Los pares de sesiones de grupos distintos que se empalman y tocan a un grupo movible, una vez por par de grupos
    y día y hora, con los grupos de la entrada que chocan."""
    found: dict[tuple[str, ...], str] = {}
    ordered = sorted(busy, key=lambda item: (item.day, item.start))
    for i, first in enumerate(ordered):
        for second in ordered[i + 1 :]:
            # En orden de día e inicio: las que siguen empiezan después de que esta termina.
            if second.day != first.day or second.start >= first.end:
                break
            if first.group_id == second.group_id or not (first.movable or second.movable):
                continue
            ids = sorted({item.group_id for item in (first, second) if item.group_id is not None})
            when = f"día {second.day} a las {second.start // 60:02d}:{second.start % 60:02d}"
            found.setdefault((*ids, when), when)

    return [(list(key[:-1]), when) for key, when in found.items()]


def _group_violations(data: SolverInput, report: _Report, group: GroupInput, sessions: list[ProposedSession]) -> None:
    campus = next(campus for campus in data.campuses if campus.code == group.campus_code)
    day_start, day_end = _minutes(campus.day_start), _minutes(campus.day_end)
    outer = data.outer_window
    teacher = next((teacher for teacher in data.teachers if teacher.id == group.teacher_id), None)
    rooms = {room.id: room for room in data.rooms}
    own = (group.department_id,)

    def add(rule: str, message: str, departments: tuple[str, ...] = own, **ids: str | None) -> None:
        report.add(data.state_of(rule, departments), rule, [group.id], message, **ids)

    for session in sessions:
        start, end = _minutes(session.starts_at), _minutes(session.ends_at)
        when = f"día {session.day} de {session.starts_at} a {session.ends_at}"
        outside_grid = (
            session.day not in campus.days
            or start < day_start
            or end > day_end
            or (start - day_start) % campus.block_minutes
            or (end - day_start) % campus.block_minutes
        )
        if (
            outer is not None
            and data.state_of("HC-04", own) is not RuleState.BLOCKS
            and not _inside_outer(outer, session.day, start, end)
        ):
            # C13 (art. 157, M1): fuera de la ventana exterior es duro, aunque HC-04 esté en Avisa o Apagado, y sea
            # que la sesión caiga dentro de la rejilla del campus o fuera de ella.
            message = f"La sesión del {when} cae fuera del límite exterior de HC-04 (art. 157)."
            report.add(RuleState.BLOCKS, "HC-04", [group.id], message)
        elif outside_grid:
            add("HC-04", f"La sesión del {when} cae fuera de la rejilla de {campus.code}.")
        if teacher is not None and _overlaps(teacher.unavailable, session.day, start, end):
            add("HC-09", f"El docente no está disponible el {when}.", teacher_id=teacher.id)
        room = rooms.get(session.room_id) if session.room_id is not None else None
        if room is None:
            continue
        both = own if room.owner_department_id is None else (*own, room.owner_department_id)
        percent = data.rule_params.capacity_overage_percent
        if room.capacity * (100 + percent) < group.capacity * 100:
            add("HC-05", f"El salón tiene {room.capacity} lugares y el grupo {group.capacity}.", room_id=room.id)
        if (
            group.needs_lab
            and session.kind == SessionKind.PRACTICE
            and room.type not in data.rule_params.practice_space_types
        ):
            add("HC-06", f"La práctica del {when} necesita laboratorio, taller o sala de cómputo.", room_id=room.id)
        if room.owner_department_id is not None and room.owner_department_id != group.department_id:
            loans = [
                (_minutes(loan.starts_at), _minutes(loan.ends_at))
                for loan in data.agreements
                if loan.room_id == room.id
                and loan.day == session.day
                and (
                    loan.group_id == group.id
                    or (loan.group_id is None and loan.to_department_id == group.department_id)
                )
            ]
            if not _covered(loans, start, end):
                add(
                    "HC-10",
                    f"El salón es de otro departamento y no hay préstamo para el {when}.",
                    both,
                    room_id=room.id,
                )
        if _overlaps(room.blocks, session.day, start, end):
            add("HC-11", f"El salón está bloqueado el {when}.", both, room_id=room.id)

    if sessions:
        scheduled = sum(_minutes(session.ends_at) - _minutes(session.starts_at) for session in sessions)
        required = group.weekly_hours * 60
        if abs(scheduled - required) > data.weekly_hours_tolerance:
            add("HC-12", f"Tiene {scheduled} min de los {required} semanales.")


def _inside_outer(outer: OuterWindow, day: int, start: int, end: int) -> bool:
    """Si la sesión cabe en la ventana exterior de HC-04: exactamente `outer_window` (C13, M1), como
    `OuterWindow::contains` en PHP; no la unión con la del campus."""
    return day in outer.days and _minutes(outer.day_start) <= start and end <= _minutes(outer.day_end)


def _teacher_hours(data: SolverInput, report: _Report) -> None:
    """HC-08 (`TeacherHours` sobre `ContractState`): el límite del docente es `remaining_hours` más las horas de sus
    grupos fijos y lleva las de todos sus grupos; si se pasa, una violación (o aviso, según el estado del departamento
    del grupo) en cada grupo movible suyo."""
    for teacher in data.teachers:
        groups = [group for group in data.groups if group.teacher_id == teacher.id]
        fixed = sum(group.weekly_hours for group in groups if not group.movable)
        total = sum(group.weekly_hours for group in groups)
        limit = teacher.remaining_hours + fixed
        if total <= limit:
            continue
        message = f"El docente suma {total} h y su límite es {limit} h: se pasa por {total - limit} h."
        for group in groups:
            if group.movable:
                state = data.state_of("HC-08", (group.department_id,))
                report.add(state, "HC-08", [group.id], message, teacher_id=teacher.id)


def _minutes(clock: str) -> int:
    return int(clock[:2]) * 60 + int(clock[3:])


def _span(slot: TimeSlot) -> tuple[int, int]:
    return _minutes(slot.starts_at), _minutes(slot.ends_at)


def _overlaps(slots: list[TimeSlot], day: int, start: int, end: int) -> bool:
    return any(slot.day == day and start < _minutes(slot.ends_at) and _minutes(slot.starts_at) < end for slot in slots)


def _covered(ranges: list[tuple[int, int]], start: int, end: int) -> bool:
    """Si la unión de los rangos cubre todo [start, end), como `RoomLoan::covers`."""
    reached = start
    for range_start, range_end in sorted(ranges):
        if range_start > reached:
            break
        reached = max(reached, range_end)

    return reached >= end
