"""Los avisos cometidos en la salida y el verificador con estados por regla (RC-01, RC-02, C3, C13; Task 6f)."""

import pytest

from app.contract import RunStatus, parse_input, parse_output, to_dict
from app.engine import CpSatEngine, RunContext
from app.model.verify import RuleViolations, hard_violations, rule_violations
from tests.instances import campus, group, instance, room, session, slot, teacher
from tests.test_fixtures_cpsat import fixture, problems_of

D1, D2 = "d001", "d002"


def sessions(*items: dict, group_id: str = "g1") -> list:
    output = {
        "version": 2,
        "run_id": "prueba",
        "status": "feasible",
        "sessions": [{"group_id": group_id, "changed": True, **item} for item in items],
        "unscheduled": [],
        "hard_violations": [],
        "soft_score": {"total": 0, "by_rule": {}},
        "metrics": {"elapsed_seconds": 0, "engine": "t", "engine_version": "1"},
    }

    return parse_output(output).sessions


def check(data: dict, proposed: list) -> RuleViolations:
    return rule_violations(parse_input(data), proposed)


def rules_of(found: list) -> list[str]:
    return sorted(item.rule for item in found)


def unavailable_input(**states: str) -> dict:
    return instance(
        version=2,
        rule_states={name.replace("HC", "HC-"): state for name, state in states.items()},
        groups=[group("g1", 1, teacher_id="t1", candidate_room_ids=["r1"])],
        teachers=[teacher("t1", unavailable=[slot(1, "07:00", "08:00")])],
        rooms=[room("r1")],
    )


@pytest.mark.parametrize(
    ("state", "hard", "warned"),
    [("warns", [], ["HC-09"]), ("blocks", ["HC-09"], []), ("off", [], [])],
)
def test_verify_hc09_en_avisa_va_a_warnings_y_no_a_duras(state: str, hard: list, warned: list):
    found = check(unavailable_input(HC09=state), sessions(session(1, "07:00", "08:00", "r1")))

    assert rules_of(found.hard) == hard
    assert rules_of(found.warnings) == warned
    assert (
        hard_violations(parse_input(unavailable_input(HC09=state)), sessions(session(1, "07:00", "08:00", "r1")))
        == found.hard
    )


def test_verify_hc01_y_hc02_siguen_duras():
    """HC-01 y HC-02 son físicas (RC-03): su estado solo puede ser Bloquea."""
    data = instance(
        version=2,
        rule_states={"HC-01": "blocks", "HC-02": "blocks"},
        groups=[group("g1", 1, teacher_id="t1"), group("g2", 1, teacher_id="t1")],
        teachers=[teacher("t1")],
        rooms=[room("r1")],
    )
    proposed = sessions(session(1, "07:00", "08:00", "r1")) + sessions(
        session(1, "07:00", "08:00", "r1"), group_id="g2"
    )

    found = check(data, proposed)

    assert rules_of(found.hard) == ["HC-01", "HC-02"]
    assert found.warnings == []


def outer_input(state: str) -> dict:
    return instance(
        version=2,
        rule_states={"HC-04": state},
        campuses=[campus(day_start="10:00", day_end="12:00", days=[1, 2])],
        outer_window={"day_start": "07:00", "day_end": "22:00", "days": [1, 2, 3, 4, 5]},
        groups=[group("g1", 1)],
        rooms=[room("r1")],
    )


def test_verify_c13_fuera_de_la_ventana_exterior_es_dura_aun_apagada():
    data = outer_input("off")

    late = check(data, sessions(session(1, "22:00", "23:00", "r1")))
    between = check(data, sessions(session(1, "08:00", "09:00", "r1")))
    inside = check(data, sessions(session(1, "10:00", "11:00", "r1")))

    assert rules_of(late.hard) == ["HC-04"]
    assert (between.hard, between.warnings) == ([], [])
    assert (inside.hard, inside.warnings) == ([], [])


def test_verify_hc04_entre_la_ventana_del_campus_y_la_exterior_sigue_el_estado():
    proposed = sessions(session(3, "08:00", "09:00", "r1"))

    warned = check(outer_input("warns"), proposed)
    blocked = check(outer_input("blocks"), proposed)

    assert (rules_of(warned.hard), rules_of(warned.warnings)) == ([], ["HC-04"])
    assert (rules_of(blocked.hard), rules_of(blocked.warnings)) == (["HC-04"], [])


@pytest.mark.parametrize(("percent", "expected"), [(10, []), (9, ["HC-05"])])
def test_verify_hc05_respeta_el_sobrecupo(percent: int, expected: list):
    data = instance(
        version=2,
        rule_params={"capacity_overage_percent": percent},
        groups=[group("g1", 1, capacity=33)],
        rooms=[room("r1", capacity=30)],
    )

    assert rules_of(check(data, sessions(session(1, "07:00", "08:00", "r1"))).hard) == expected


def test_verify_hc06_usa_los_tipos_de_espacio_del_contrato():
    data = instance(
        version=2,
        rule_params={"practice_space_types": ["aula"]},
        groups=[group("g1", 1, needs_lab=True, practice_hours=1)],
        rooms=[room("r1", type="aula"), room("r2", type="laboratorio")],
    )

    assert check(data, sessions(session(1, "07:00", "08:00", "r1", kind="practica"))).hard == []
    assert rules_of(check(data, sessions(session(1, "07:00", "08:00", "r2", kind="practica"))).hard) == ["HC-06"]


def test_verify_hc03_resuelve_por_par_de_departamentos():
    """Pares d1-d1 (d1 relaja HC-03: Avisa) y d1-d2 (d2 bloquea): el primero es aviso y el segundo, duro."""
    data = instance(
        version=2,
        rule_states={"HC-03": "blocks"},
        department_rule_states={D1: {"HC-03": "warns"}},
        groups=[
            group("a1", 1, department_id=D1, cohorts=["k1"]),
            group("a2", 1, department_id=D1, cohorts=["k1"]),
            group("b1", 1, department_id=D1, cohorts=["k2"]),
            group("b2", 1, department_id=D2, cohorts=["k2"]),
        ],
        rooms=[room(f"r{i}") for i in range(4)],
    )
    proposed = [
        *sessions(session(1, "07:00", "08:00", "r0"), group_id="a1"),
        *sessions(session(1, "07:00", "08:00", "r1"), group_id="a2"),
        *sessions(session(2, "07:00", "08:00", "r2"), group_id="b1"),
        *sessions(session(2, "07:00", "08:00", "r3"), group_id="b2"),
    ]

    found = check(data, proposed)

    assert [sorted(item.group_ids) for item in found.warnings] == [["a1", "a2"]]
    assert [sorted(item.group_ids) for item in found.hard] == [["b1", "b2"]]


def test_verify_hc08_en_avisa_va_a_warnings():
    data = instance(
        version=2,
        rule_states={"HC-08": "warns"},
        groups=[group("g1", 2, teacher_id="t1")],
        teachers=[teacher("t1", remaining_hours=1)],
        rooms=[room("r1")],
    )

    found = check(data, sessions(session(1, "07:00", "08:00", "r1"), session(2, "07:00", "08:00", "r1")))

    assert rules_of(found.warnings) == ["HC-08"]
    assert found.hard == []


def test_salida_con_avisos_es_feasible():
    """C3: un aviso inevitable no vuelve parcial la corrida; va a `warnings` y al log."""
    data = instance(
        version=2,
        rule_states={"HC-09": "warns"},
        groups=[group("g1", 2, teacher_id="t1", candidate_room_ids=["r1"])],
        teachers=[teacher("t1", unavailable=[slot(1, "07:00", "10:00"), slot(2, "07:00", "10:00")])],
        rooms=[room("r1")],
    )
    parsed = parse_input(data)

    output = CpSatEngine().solve(parsed, RunContext(threads=2))

    assert output.status == RunStatus.FEASIBLE
    assert output.hard_violations == []
    assert {warning.rule for warning in output.warnings} == {"HC-09"}
    assert len(output.warnings) == 2
    assert any(line.startswith("2 avisos cometidos: HC-09 x2") for line in output.log), output.log
    assert to_dict(parse_output(to_dict(output)))["warnings"]


def test_la_salida_v1_no_trae_warnings():
    data = instance(groups=[group("g1", 1, candidate_room_ids=["r1"])], rooms=[room("r1")])

    output = CpSatEngine().solve(parse_input(data), RunContext(threads=2))

    assert output.warnings == []
    assert "warnings" not in to_dict(output)
    assert not any("avisos cometidos" in line for line in output.log)


@pytest.mark.parametrize("name", ["tiny", "small", "medium"])
def test_fixtures_v1_cpsat_cero_duras_y_cero_avisos(name: str):
    data, _ = fixture(name)

    output = CpSatEngine().solve(data, RunContext(threads=2))

    assert problems_of(data, output) == []
    assert output.hard_violations == []
    assert output.warnings == []
