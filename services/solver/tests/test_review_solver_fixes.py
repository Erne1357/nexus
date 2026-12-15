"""Hallazgos de la revisión del riel de choques (M1, M2, M4): la ventana exterior de C13, el orden R8 de la mejora y la
rejilla ancha de un vecindario."""

import time

from ortools.sat.python import cp_model

from app.contract import parse_input
from app.contract.output import ProposedSession
from app.model import search as search_module
from app.model.data import ModelData
from app.model.phases import SearchLimits
from app.model.search import Search, _sub_input, improve
from app.model.variables import DomainOptions, build_variables
from tests.instances import campus, group, instance, room, slot, teacher
from tests.test_model_report_warnings import check, rules_of, sessions

D2 = "d002"
OUTER = {"day_start": "07:00", "day_end": "22:00", "days": [1, 2, 3, 4, 5]}


def early_campus_input(state: str) -> dict:
    """Campus de lunes a viernes desde las 06:00 (antes del límite exterior de 07:00) con HC-04 en `state`."""
    return instance(
        version=2,
        rule_states={"HC-04": state},
        campuses=[campus(day_start="06:00", day_end="12:00", days=[1, 2, 3, 4, 5])],
        outer_window=OUTER,
        groups=[group("g1", 1)],
        rooms=[room("r1")],
    )


def test_hc04_c13_la_ventana_exterior_no_se_une_con_la_del_campus_en_verify():
    """M1: una sesión dentro de la rejilla del campus pero antes de las 07:00 es dura con HC-04 en Avisa o Apagado,
    como la rechaza `OuterWindow::contains` en PHP; con HC-04 en Bloquea rige la ventana del campus."""
    early = sessions({"day": 1, "starts_at": "06:00", "ends_at": "07:00", "room_id": "r1", "kind": "teoria"})

    for state in ("warns", "off"):
        found = check(early_campus_input(state), early)
        assert rules_of(found.hard) == ["HC-04"]
        assert found.warnings == []
    blocked = check(early_campus_input("blocks"), early)
    assert (blocked.hard, blocked.warnings) == ([], [])


def test_hc04_c13_el_modelo_no_ofrece_horas_fuera_de_la_ventana_exterior():
    """M1: con HC-04 en Avisa, el dominio del grupo empieza a las 07:00 aunque el campus abra a las 06:00."""
    parsed = ModelData.of(parse_input(early_campus_input("warns")))
    variables = build_variables(cp_model.CpModel(), parsed, DomainOptions(pool_rooms=False, all_tiers=True))
    starts = {option.windows[0].start for option in variables.groups["g1"].options}

    assert starts
    assert min(starts) == 7 * 60


def test_hc04_c13_la_rejilla_de_un_vecindario_es_la_de_la_entrada_completa():
    """M4: un vecindario con solo grupos en Bloquea arma la misma rejilla ancha que el modelo completo, para que los
    bloques de `chosen` y de la pista sean los mismos."""
    data = parse_input(
        instance(
            version=2,
            rule_states={"HC-04": "blocks"},
            department_rule_states={D2: {"HC-04": "warns"}},
            campuses=[campus(day_start="08:00", day_end="12:00", days=[1, 2, 3, 4, 5])],
            outer_window=OUTER,
            groups=[group("g1", 1), group("g2", 1, department_id=D2)],
            rooms=[room("r1")],
        )
    )
    full = ModelData.of(data)
    placed = ProposedSession(
        group_id="g2", day=1, starts_at="09:00", ends_at="10:00", room_id="r1", kind="teoria", changed=True
    )
    search = Search(sessions={"g2": [placed]})
    sub_input = _sub_input(data, search, {"g1"})

    assert full.grids["C1"].start == 7 * 60
    assert ModelData.of(sub_input).grids["C1"].start == 8 * 60
    assert ModelData.of(sub_input, data).grids["C1"] == full.grids["C1"]


def test_r8_un_vecindario_que_sube_los_avisos_no_se_acepta_aunque_baje_el_puntaje(monkeypatch):
    """M2: la resolución de nivel no termina nunca (UNKNOWN) y la de las reglas solo ve el puntaje: lleva a g a la hora
    que prefiere su docente, pero en la que no está disponible (HC-09 en Avisa, un aviso más). El vecindario se
    descarta y g se queda sin aviso."""
    solve_until = search_module.solve_until
    seen: list[cp_model.CpModel] = []

    def level_never_ends(model, deadline, limits, seed, on_solution=None):
        solver, status = solve_until(model, deadline, limits, seed, on_solution)
        # La primera resolución de cada vecindario (la de avisos y nivel) no termina nunca.
        if not any(model is other for other in seen):
            seen.append(model)
            return solver, cp_model.UNKNOWN
        return solver, status

    monkeypatch.setattr(search_module, "solve_until", level_never_ends)
    data = parse_input(
        instance(
            version=2,
            rule_states={"HC-09": "warns"},
            campuses=[campus(days=[1], day_end="12:00")],
            groups=[group("g", 1, teacher_id="t1")],
            teachers=[teacher("t1", preferred=[slot(1, "07:00", "08:00")], unavailable=[slot(1, "07:00", "08:00")])],
            rooms=[room("r1")],
            soft_weights={"SC-04": 4},
        )
    )
    placed = [
        ProposedSession(
            group_id="g", day=1, starts_at="09:00", ends_at="10:00", room_id="r1", kind="teoria", changed=True
        )
    ]
    search = Search(sessions={"g": placed}, chosen={"g": (((1, 1),), 2)}, tiers={"g": 1})

    result = improve(ModelData.of(data), search, time.perf_counter() + 3, limits=SearchLimits(workers=1), seed=7)

    assert result.warn == 0
    assert {(session.day, session.starts_at) for session in search.sessions["g"]} == {(1, "09:00")}
