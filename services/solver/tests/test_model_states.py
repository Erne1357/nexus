"""Estados por instancia en `ModelData` (RC-01, RC-02, S8): `active()` significa «Bloquea»."""

import json
from collections import Counter
from math import ceil

import pytest
from ortools.sat.python import cp_model

from app.contract import parse_input
from app.contract.input import CampusGrid
from app.contract.rules import OuterWindow, RuleState
from app.model.constraints import add_hard_constraints
from app.model.data import ModelData
from app.model.objective import add_objective
from app.model.pattern import Grid
from app.model.variables import _static_rooms, build_variables
from tests.conftest import fixtures_dir
from tests.instances import campus, group, instance, model_data, room, session, slot

D1, D2 = "d001", "d002"


def test_rc01_active_significa_bloquea():
    data = model_data(instance(version=2, rule_states={"HC-09": "warns"}))

    assert data.active("HC-09") is False
    assert data.enabled("HC-09") is True
    assert data.warns("HC-09") is True
    assert data.state("HC-09") is RuleState.WARNS
    assert data.active("HC-05") is True
    assert data.warns("HC-05") is False


def test_rc01_una_regla_apagada_no_esta_habilitada():
    data = model_data(instance(version=2, rule_states={"HC-09": "off"}))

    assert data.enabled("HC-09") is False
    assert data.active("HC-09") is False


def test_hc03_rc02_el_estado_de_la_cohorte_es_el_mas_estricto_de_sus_grupos():
    cohort = "plan:p001:1:C1"
    groups = [
        group("g1", cohorts=[cohort], department_id=D1),
        group("g2", cohorts=[cohort], department_id=D2, movable=False),
    ]
    states = {"HC-03": "blocks"}
    mixed = model_data(
        instance(
            version=2,
            groups=groups,
            rule_states={"HC-03": "warns"},
            department_rule_states={D2: states},
        )
    )
    assert mixed.cohort_departments[cohort] == frozenset({D1, D2})
    assert mixed.cohort_state(cohort) is RuleState.BLOCKS

    only_d1 = model_data(
        instance(version=2, groups=[groups[0]], rule_states={"HC-03": "warns"}, department_rule_states={D2: states})
    )
    assert only_d1.cohort_state(cohort) is RuleState.WARNS


def test_hc03_los_fijos_de_la_cohorte_guardan_su_departamento():
    cohort = "plan:p001:1:C1"
    fixed = group(
        "fijo", cohorts=[cohort], department_id=D2, movable=False, fixed_sessions=[session(1, "07:00", "08:00")]
    )
    data = model_data(instance(groups=[fixed]))

    assert data.cohort_fixed[cohort] == {1: [(420, 480)]}
    assert data.cohort_fixed_dept[cohort] == {1: [(420, 480, D2)]}


def test_hc10_s8_incluye_al_dueno_del_salon():
    g = group("g1", department_id=D1)
    base = {"groups": [g], "rooms": [room("r1", owner_department_id=D2)], "version": 2}
    off_d1 = {D1: {"HC-10": "off"}, D2: {"HC-10": "blocks"}}
    data = model_data(instance(**base, department_rule_states=off_d1))
    assert data.room_departments(data.groups["g1"], "r1") == (D1, D2)
    assert data.room_check("r1", data.groups["g1"], 1, 420, 480).blocked_by == "HC-10"

    both_off = {D1: {"HC-10": "off"}, D2: {"HC-10": "off"}}
    data = model_data(instance(**base, department_rule_states=both_off))
    check = data.room_check("r1", data.groups["g1"], 1, 420, 480)
    assert check.blocked_by is None
    assert check.warns == ()


def test_hc10_en_avisa_no_bloquea_pero_avisa():
    data = model_data(
        instance(
            version=2,
            groups=[group("g1", department_id=D1)],
            rooms=[room("r1", owner_department_id=D2)],
            rule_states={"HC-10": "warns"},
        )
    )
    check = data.room_check("r1", data.groups["g1"], 1, 420, 480)

    assert check.blocked_by is None
    assert check.warns == ("HC-10",)


def test_hc11_bloquea_antes_que_hc10_y_room_reason_lo_conserva():
    data = model_data(
        instance(
            groups=[group("g1", department_id=D1)],
            rooms=[room("r1", owner_department_id=D2, blocks=[slot(1, "07:00", "08:00")])],
        )
    )
    g = data.groups["g1"]

    assert data.room_check("r1", g, 1, 420, 480).blocked_by == "HC-11"
    assert data.room_reason("r1", D1, 1, 420, 480, "g1") == "HC-11"
    assert data.room_check("r1", g, 2, 420, 480).blocked_by == "HC-10"


def test_hc02_es_fisico_y_solo_mira_la_base():
    data = model_data(
        instance(
            version=2,
            groups=[group("g1", department_id=D1)],
            rooms=[room("r1", busy=[slot(1, "07:00", "08:00")])],
            department_rule_states={D1: {"HC-02": "off"}},
        )
    )

    assert data.room_check("r1", data.groups["g1"], 1, 420, 480).blocked_by == "HC-02"


def test_hc05_sobrecupo_porcentual():
    def fits(percent: int) -> bool:
        data = model_data(
            instance(
                version=2,
                rule_params={"capacity_overage_percent": percent},
                groups=[group("g1", capacity=33)],
                rooms=[room("r1", capacity=30)],
            )
        )
        return data.fits_capacity("r1", data.groups["g1"])

    assert fits(10) is True
    assert fits(9) is False  # 30 * 109 = 3270 < 3300
    assert fits(0) is False


def test_hc05_el_minimo_de_capacidad_es_el_techo_del_porcentaje():
    data = model_data(
        instance(version=2, rule_params={"capacity_overage_percent": 10}, groups=[group("g1", capacity=33)])
    )

    assert data.min_capacity(data.groups["g1"]) == ceil(33 * 100 / 110) == 30


def test_hc06_los_tipos_de_practica_vienen_del_contrato():
    rooms = [room("r1", type="sala_computo"), room("r2", type="laboratorio")]
    default = model_data(instance(rooms=rooms))
    assert default.is_practice_space("r1")
    assert default.is_practice_space("r2")

    narrowed = model_data(instance(version=2, rooms=rooms, rule_params={"practice_space_types": ["laboratorio"]}))
    assert not narrowed.is_practice_space("r1")
    assert narrowed.is_practice_space("r2")


def test_warn_weight_sale_del_contrato():
    data = model_data(instance(version=2, warn_weights={"HC-09": 7}))

    assert data.warn_weight("HC-09") == 7
    assert data.warn_weight("HC-05") == 50


def test_hc04_la_rejilla_ancha_cubre_la_exterior_alineada_a_los_bloques():
    narrow = CampusGrid.model_validate(campus(day_start="08:30", day_end="10:30", block_minutes=60, days=[1, 2, 6]))
    wide = Grid.of(narrow, OuterWindow(day_start="07:00", day_end="22:00", days=[1, 2, 3, 4, 5]))

    assert wide.start == 450  # 07:30: alineada a los bloques del campus, sin bajar de las 07:00
    assert wide.end == 1290  # 21:30
    assert wide.days == (1, 2, 3, 4, 5, 6)
    assert wide.blocks == 14
    assert Grid.of(narrow).start == 510


@pytest.mark.parametrize(
    ("name", "variables", "constraints"), [("tiny", 436, 501), ("small", 544, 783), ("medium", 1447, 1793)]
)
def test_v1_no_cambia_el_modelo(name, variables, constraints):
    """Compatibilidad v1 (spec §10): la cuenta de variables y restricciones es la de antes del cambio."""
    data = ModelData.of(parse_input(json.loads((fixtures_dir() / "v1" / name / "input.json").read_text())))
    model = cp_model.CpModel()
    built = build_variables(model, data)
    add_hard_constraints(model, built, data)
    add_objective(model, built, data)

    assert (len(model.proto.variables), len(model.proto.constraints)) == (variables, constraints)


def _variables(data: ModelData):
    return build_variables(cp_model.CpModel(), data)


def test_hc05_rc01_el_estado_es_del_departamento_del_grupo_en_dominio_y_salones():
    """Un grupo de 33 y un salón de 30: bloquea en d1 (sin salón), no bloquea donde HC-05 está apagada o avisa."""
    groups = [group("g1", 1, capacity=33, department_id=D1), group("g2", 1, capacity=33, department_id=D2)]
    base = {"version": 2, "groups": groups, "rooms": [room("r1", capacity=30)]}
    data = model_data(
        instance(
            **base,
            rule_params={"capacity_overage_percent": 0},
            department_rule_states={D1: {"HC-05": "blocks"}, D2: {"HC-05": "off"}},
        )
    )
    variables = _variables(data)

    assert _static_rooms(data, data.groups["g1"]) == ([], Counter({"HC-05": 1}))
    assert _static_rooms(data, data.groups["g2"]) == (["r1"], Counter())
    assert variables.groups["g1"].threshold == 33
    assert variables.groups["g2"].threshold == 0

    warns = model_data(instance(**base, rule_states={"HC-05": "warns"}))
    assert _static_rooms(warns, warns.groups["g1"])[0] == ["r1"]
    assert _variables(warns).groups["g1"].threshold == 0


def test_hc03_rc02_la_ventana_se_rechaza_solo_si_la_cohorte_tiene_un_fijo_que_bloquea():
    """HC-03 en Avisa para d1 y Bloquea para d2: el fijo de d1 no rechaza la ventana; el de d2 sí."""
    cohort = "plan:p001:1:C1"
    free = group("libre", 1, cohorts=[cohort], department_id=D1)

    def windows(fixed_department: str) -> set:
        fijo = group(
            "fijo",
            cohorts=[cohort],
            department_id=fixed_department,
            movable=False,
            fixed_sessions=[session(1, "07:00", "08:00")],
        )
        data = model_data(
            instance(
                version=2,
                groups=[fijo, free],
                rooms=[room("r1")],
                rule_states={"HC-03": "warns"},
                department_rule_states={D2: {"HC-03": "blocks"}},
            )
        )
        domain = _variables(data).groups["libre"]
        return {key[:2] for key in domain.windows}, domain.rejected_options["HC-03"]

    mixed_only_d1 = windows(D1)
    assert (1, 0) in mixed_only_d1[0]
    assert mixed_only_d1[1] == 0

    blocked_by_d2 = windows(D2)
    assert blocked_by_d2[1] > 0
    assert (1, 0) not in blocked_by_d2[0]


def _state_cases() -> list[dict]:
    return json.loads((fixtures_dir() / "states" / "cases.json").read_text())


@pytest.mark.parametrize("case", _state_cases(), ids=lambda case: case["name"])
def test_builder_y_model_data_resuelven_igual(case):
    """La tabla compartida con `PhpHeuristicEngineTest` (`Builder y ModelData resuelven igual`): la heurística en PHP
    (`InstanceRules`) y este modelo dan los mismos estados."""
    groups = [group(g["id"], department_id=g["department_id"], cohorts=g["cohorts"]) for g in case["groups"]]
    rooms = [room(r["id"], owner_department_id=r["owner"]) for r in case["rooms"]]
    data = model_data(
        instance(
            version=2,
            groups=groups,
            rooms=rooms,
            rule_states=case["rule_states"],
            department_rule_states=case["department_rule_states"],
        )
    )
    by_id = {g["id"]: data.groups[g["id"]] for g in case["groups"]}

    for query in case["queries"]:
        if query["kind"] == "group":
            found = data.state(query["rule"], data.group_departments(by_id[query["group"]]))
        elif query["kind"] == "cohort":
            found = data.cohort_state(query["key"])
        else:
            found = data.state(query["rule"], data.room_departments(by_id[query["group"]], query["room"]))

        assert found.value == query["expect"], (case["name"], query)
