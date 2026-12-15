"""Lo que el modelo lee de la entrada, indexado una sola vez: rejillas, grupos, salones, préstamos y la ocupación fija.

Traduce el contrato como lo hace PHP (`Evaluation/ContractState` y `Engines/PhpHeuristic/Builder`):

- Los grupos con `movable = false` entran con sus `fixed_sessions` como ocupación fija de su docente, de sus salones y
  de sus cohortes. Los `fixed_sessions` de un grupo movible no cuentan: el grupo se programa desde cero (PS-07).
- `teachers[].busy` es ocupación fija del docente en cualquier campus (HC-01 no ve campus) y `rooms[].busy`, del salón.
- Un salón con dueño de otro departamento se puede usar donde la unión de los préstamos aceptados (`agreements`) de
  ese salón y ese día que le tocan al grupo cubre toda la sesión (HC-10; los contiguos cubren juntos, como `RoomLoan`).
  Un préstamo con `group_id` es solo de ese grupo, como en el validador; uno sin él, de todo el departamento, como lo
  traduce `ContractState` mientras la entrada no traiga el grupo.
- Todo traslape se cuenta en minutos con intervalos medio abiertos: dos sesiones contiguas no se empalman.
"""

from collections import defaultdict
from collections.abc import Iterable
from dataclasses import dataclass, field

from app.contract.input import GroupInput, RoomInput, SolverInput, TeacherInput, TimeSlot
from app.contract.rules import RuleState

from .pattern import Grid, minutes

#: Las reglas duras del contrato, en orden.
HARD_RULES = tuple(f"HC-{number:02d}" for number in range(1, 14))

#: Un rango ocupado en un día: [inicio, fin) en minutos.
Span = tuple[int, int]


def overlaps(spans: list[Span], start: int, end: int) -> bool:
    """Si algún rango se empalma con [start, end)."""
    return any(start < span_end and span_start < end for span_start, span_end in spans)


def covered(ranges: list[Span], start: int, end: int) -> bool:
    """Si la unión de los rangos cubre todo [start, end), como `RoomLoan::covers`."""
    reached = start
    for range_start, range_end in sorted(ranges):
        if range_start > reached:
            break
        reached = max(reached, range_end)

    return reached >= end


@dataclass(frozen=True)
class RoomCheck:
    """Lo que dice cada regla de salón sobre una ventana: la primera que bloquea (HC-11, HC-02, HC-10) y las que solo
    avisan."""

    blocked_by: str | None
    warns: tuple[str, ...] = ()


@dataclass
class ModelData:
    """La entrada lista para armar el modelo. El estado de cada regla sale de `source` (RC-01, RC-02): `active` es
    «Bloquea», `enabled` es «Bloquea o Avisa»."""

    source: SolverInput
    practice_types: frozenset[str]
    #: Las rejillas de los campus: la ancha (con el límite exterior de HC-04, C13) solo en un campus con algún grupo
    #: movible con HC-04 en Avisa o Apagado; en los demás, la del campus. Todo índice de bloque es de esta rejilla.
    grids: dict[str, Grid]
    groups: dict[str, GroupInput]
    movable: list[GroupInput]
    teachers: dict[str, TeacherInput]
    rooms: dict[str, RoomInput]
    rooms_by_campus: dict[str, list[str]]
    #: docente -> día -> rangos no disponibles (HC-09).
    teacher_unavailable: dict[str, dict[int, list[Span]]] = field(default_factory=dict)
    #: docente -> día -> rangos ocupados fuera de la corrida o por grupos fijos (HC-01).
    teacher_fixed: dict[str, dict[int, list[Span]]] = field(default_factory=dict)
    #: salón -> día -> rangos ocupados fuera de la corrida o por grupos fijos (HC-02).
    room_fixed: dict[str, dict[int, list[Span]]] = field(default_factory=dict)
    #: salón -> día -> rangos bloqueados (HC-11).
    room_blocks: dict[str, dict[int, list[Span]]] = field(default_factory=dict)
    #: cohorte -> día -> rangos ocupados por grupos fijos (HC-03).
    cohort_fixed: dict[str, dict[int, list[Span]]] = field(default_factory=dict)
    #: La ventana propia de cada campus (la rejilla estrecha, la de HC-04 en Bloquea).
    windows: dict[str, Grid] = field(default_factory=dict)
    #: cohorte -> día -> (inicio, fin, departamento del grupo fijo) (HC-03 por instancia).
    cohort_fixed_dept: dict[str, dict[int, list[tuple[int, int, str]]]] = field(default_factory=dict)
    #: cohorte -> departamentos de todos sus grupos, movibles y fijos (RC-02: HC-03 es por clave de cohorte).
    cohort_departments: dict[str, frozenset[str]] = field(default_factory=dict)
    #: (salón, departamento) -> día -> rangos prestados a todo el departamento (HC-10).
    loans: dict[tuple[str, str], dict[int, list[Span]]] = field(default_factory=dict)
    #: (salón, grupo) -> día -> rangos prestados a un solo grupo (`agreements[].group_id`).
    group_loans: dict[tuple[str, str], dict[int, list[Span]]] = field(default_factory=dict)

    @classmethod
    def of(cls, data: SolverInput, wide_from: SolverInput | None = None) -> "ModelData":
        """Los datos indexados de la entrada. La rejilla ancha de C13 se decide con los grupos movibles de `wide_from`
        (la entrada completa, si `data` es la de un vecindario), para que los bloques del vecindario sean los del
        modelo completo (M4)."""
        groups = {group.id: group for group in data.groups}
        rooms_by_campus: dict[str, list[str]] = defaultdict(list)
        for room in data.rooms:
            rooms_by_campus[room.campus_code].append(room.id)

        windows = {campus.code: Grid.of(campus) for campus in data.campuses}
        wide = {
            group.campus_code
            for group in (wide_from or data).groups
            if group.movable and data.state_of("HC-04", (group.department_id,)) is not RuleState.BLOCKS
        }
        model = cls(
            source=data,
            practice_types=frozenset(data.rule_params.practice_space_types),
            grids={
                campus.code: Grid.of(campus, data.outer_window if campus.code in wide else None)
                for campus in data.campuses
            },
            windows=windows,
            groups=groups,
            movable=[group for group in data.groups if group.movable],
            teachers={teacher.id: teacher for teacher in data.teachers},
            rooms={room.id: room for room in data.rooms},
            rooms_by_campus=dict(rooms_by_campus),
        )

        for teacher in data.teachers:
            _add_slots(model.teacher_unavailable, teacher.id, teacher.unavailable)
            _add_slots(model.teacher_fixed, teacher.id, teacher.busy)
        for room in data.rooms:
            _add_slots(model.room_blocks, room.id, room.blocks)
            _add_slots(model.room_fixed, room.id, room.busy)
        for group in data.groups:
            if group.movable:
                continue
            for session in group.fixed_sessions:
                span = (minutes(session.starts_at), minutes(session.ends_at))
                if group.teacher_id is not None:
                    _add(model.teacher_fixed, group.teacher_id, session.day, span)
                if session.room_id is not None:
                    _add(model.room_fixed, session.room_id, session.day, span)
                for key in sorted(set(group.cohorts)):
                    _add(model.cohort_fixed, key, session.day, span)
                    _add(model.cohort_fixed_dept, key, session.day, (*span, group.department_id))
        cohort_departments: dict[str, set[str]] = defaultdict(set)
        for group in data.groups:
            for key in group.cohorts:
                cohort_departments[key].add(group.department_id)
        model.cohort_departments = {key: frozenset(found) for key, found in cohort_departments.items()}
        for agreement in data.agreements:
            span = (minutes(agreement.starts_at), minutes(agreement.ends_at))
            if agreement.group_id is None:
                _add(model.loans, (agreement.room_id, agreement.to_department_id), agreement.day, span)
            else:
                _add(model.group_loans, (agreement.room_id, agreement.group_id), agreement.day, span)

        return model

    def state(self, rule: str, departments: Iterable[str] = ()) -> RuleState:
        """El estado de la regla para una instancia: el más estricto entre sus departamentos (RC-02)."""
        return self.source.state_of(rule, departments)

    def active(self, rule: str, departments: Iterable[str] = ()) -> bool:
        """Si la regla Bloquea. En v1 coincide con estar en `hard_rules`."""
        return self.state(rule, departments) is RuleState.BLOCKS

    def enabled(self, rule: str, departments: Iterable[str] = ()) -> bool:
        """Si la regla se evalúa: Bloquea o Avisa."""
        return self.state(rule, departments) is not RuleState.OFF

    def warns(self, rule: str, departments: Iterable[str] = ()) -> bool:
        return self.state(rule, departments) is RuleState.WARNS

    def warn_weight(self, rule: str) -> int:
        return self.source.warn_weight(rule)

    def in_window(self, campus_code: str, day: int, start: int, end: int) -> bool:
        """Si la sesión [start, end) cae en la ventana propia del campus (HC-04): día, jornada y bloques completos."""
        window = self.windows[campus_code]

        return (
            day in window.days and window.start <= start and end <= window.start + window.blocks * window.block_minutes
        )

    def window_blocks(self, group: GroupInput) -> tuple[int, int, tuple[int, ...]]:
        """Los bloques y días que el grupo puede usar en su rejilla: primer bloque, cuántos y días.

        Con HC-04 en Bloquea, los de la ventana del campus; si no, los de la ventana exterior (C13, M1), la misma que
        valida `OuterWindow::contains`."""
        grid, window = self.grids[group.campus_code], self.windows[group.campus_code]
        if self.active("HC-04", self.group_departments(group)):
            return (window.start - grid.start) // grid.block_minutes, window.blocks, window.days

        outer = self.source.outer_window
        if outer is None:
            return 0, grid.blocks, grid.days
        size = grid.block_minutes
        first = max(0, -(-(minutes(outer.day_start) - grid.start) // size))
        last = min(grid.blocks, (minutes(outer.day_end) - grid.start) // size)

        return first, max(0, last - first), tuple(day for day in grid.days if day in outer.days)

    @staticmethod
    def group_departments(group: GroupInput) -> tuple[str, ...]:
        return (group.department_id,)

    def room_departments(self, group: GroupInput, room_id: str) -> tuple[str, ...]:
        """El departamento del grupo y, si el salón tiene dueño, el dueño (S8)."""
        owner = self.rooms[room_id].owner_department_id

        return (group.department_id,) if owner is None else (group.department_id, owner)

    def cohort_state(self, key: str) -> RuleState:
        """El estado de HC-03 de la clave de cohorte: el más estricto entre los grupos que la comparten."""
        return self.state("HC-03", self.cohort_departments.get(key, ()))

    @property
    def tolerance(self) -> int:
        """La tolerancia de HC-12, en minutos."""
        return self.source.weekly_hours_tolerance

    def is_practice_space(self, room_id: str) -> bool:
        return self.rooms[room_id].type in self.practice_types

    def min_capacity(self, group: GroupInput) -> int:
        """La capacidad mínima de un salón para el grupo con el sobrecupo de HC-05: el techo de `cupo / (1 + %)`."""
        percent = self.source.rule_params.capacity_overage_percent

        return -(-group.capacity * 100 // (100 + percent))

    def fits_capacity(self, room_id: str, group: GroupInput) -> bool:
        """`capacidad * (100 + %) >= cupo * 100` (HC-05 con sobrecupo)."""
        return self.rooms[room_id].capacity >= self.min_capacity(group)

    def needs_loan(self, room_id: str, department_id: str) -> bool:
        """Si el salón es de otro departamento (HC-10)."""
        owner = self.rooms[room_id].owner_department_id

        return owner is not None and owner != department_id

    def has_loans(self, room_id: str, department_id: str, group_id: str | None = None) -> bool:
        return (room_id, department_id) in self.loans or (room_id, group_id) in self.group_loans

    def has_own_loans(self, group_id: str) -> bool:
        """Si el grupo tiene préstamos solo suyos: su salón no se puede contar con el de su departamento."""
        return any(key[1] == group_id for key in self.group_loans)

    def loan_covers(
        self, room_id: str, department_id: str, day: int, start: int, end: int, group_id: str | None = None
    ) -> bool:
        ranges = self.loans.get((room_id, department_id), {}).get(day, [])
        if group_id is not None:
            ranges = ranges + self.group_loans.get((room_id, group_id), {}).get(day, [])

        return covered(ranges, start, end)

    def room_check(self, room_id: str, group: GroupInput, day: int, start: int, end: int) -> RoomCheck:
        """Lo que HC-11, HC-02 y HC-10 dicen de usar el salón en [start, end) para el grupo, cada una con el estado de
        su instancia: el grupo y el dueño del salón (S8). HC-02 es física: solo cuenta la base. La primera que
        Bloquea (en ese orden) es `blocked_by`; las que Avisan van en `warns`."""
        return self._room_check(room_id, group.department_id, group.id, day, start, end)

    def room_reason(
        self, room_id: str, department_id: str, day: int, start: int, end: int, group_id: str | None = None
    ) -> str | None:
        """La regla que Bloquea y que impide usar el salón en [start, end) a un grupo del departamento (o al grupo,
        para sus préstamos propios), o `None`: bloqueo (HC-11), ocupación fija (HC-02) o salón ajeno sin préstamo que
        lo cubra (HC-10)."""
        return self._room_check(room_id, department_id, group_id, day, start, end).blocked_by

    def _room_check(
        self, room_id: str, department_id: str, group_id: str | None, day: int, start: int, end: int
    ) -> RoomCheck:
        owner = self.rooms[room_id].owner_department_id
        departments = (department_id,) if owner is None else (department_id, owner)
        blocked: str | None = None
        warns: list[str] = []

        def judge(rule: str, state: RuleState) -> None:
            nonlocal blocked
            if state is RuleState.BLOCKS and blocked is None:
                blocked = rule
            elif state is RuleState.WARNS:
                warns.append(rule)

        if overlaps(self.room_blocks.get(room_id, {}).get(day, []), start, end):
            judge("HC-11", self.state("HC-11", departments))
        if self.active("HC-02") and overlaps(self.room_fixed.get(room_id, {}).get(day, []), start, end):
            judge("HC-02", RuleState.BLOCKS)
        if self.needs_loan(room_id, department_id) and not self.loan_covers(
            room_id, department_id, day, start, end, group_id
        ):
            judge("HC-10", self.state("HC-10", departments))

        return RoomCheck(blocked, tuple(warns))


def _add(index: dict, key: object, day: int, span: Span) -> None:
    index.setdefault(key, {}).setdefault(day, []).append(span)


def _add_slots(index: dict, key: str, slots: list[TimeSlot]) -> None:
    for slot in slots:
        _add(index, key, slot.day, (minutes(slot.starts_at), minutes(slot.ends_at)))
