"""Dominios con reglas en Avisa (HC-04, 05, 09, 10, 11, 12) y el límite exterior de HC-04 (C13, art. 157).

Cada caso se compara contra el mismo con la regla en `blocks`: Avisa no recorta el dominio, deja cometer la regla con
su costo (`Option.warn_cost`, `Window.room_cost`) y el reporte por regla sale de `WarnLedger.by_rule`.
"""

import json

from ortools.sat.python import cp_model

from app.contract import parse_input
from app.model.data import ModelData
from app.model.pattern import Grid
from app.model.room_model import _fitting, _Window
from app.model.variables import DomainOptions, Variables, build_variables, unit_options
from tests.conftest import fixtures_dir
from tests.instances import DEPARTMENT, campus, group, instance, model_data, room, slot, teacher

EXACT = DomainOptions(pool_rooms=False, all_tiers=True)
D1, D2 = "d001", "d002"


def states(**rules: str) -> dict:
    """`version=2` con el estado base de cada regla (`HC09="warns"` -> `rule_states["HC-09"]`)."""
    return {"version": 2, "rule_states": {name.replace("HC", "HC-"): state for name, state in rules.items()}}


def build(data: dict, options: DomainOptions = EXACT) -> tuple[ModelData, Variables]:
    model_input = model_data(data)

    return model_input, build_variables(cp_model.CpModel(), model_input, options)


def best_cost(variables: Variables, group_id: str) -> int:
    return min(option.warn_cost for option in variables.groups[group_id].options)


def solve_warns(data: dict) -> tuple[list[str], dict[str, int]]:
    """Programa con `lns` y devuelve los grupos programados y los avisos por regla de su mejor opción."""
    model_input = model_data(data)
    model = cp_model.CpModel()
    variables = build_variables(model, model_input, EXACT)
    model.maximize(
        1000 * sum(option.literal for domain in variables.groups.values() for option in domain.options)
        - variables.warns.expression()
    )
    for domain in variables.groups.values():
        if domain.options:
            model.add(cp_model.LinearExpr.sum([option.literal for option in domain.options]) <= 1)
    solver = cp_model.CpSolver()
    assert solver.solve(model) in (cp_model.OPTIMAL, cp_model.FEASIBLE)
    placed = [
        group_id
        for group_id, domain in variables.groups.items()
        if any(solver.boolean_value(option.literal) for option in domain.options)
    ]

    return placed, variables.warns.by_rule(solver)


def unavailable_teacher():
    return teacher("t1", unavailable=[slot(1, "07:00", "10:00"), slot(2, "07:00", "10:00")])


def test_hc09_en_avisa_permite_la_ventana_no_disponible_con_costo():
    base = instance(groups=[group("g1", 1, teacher_id="t1")], teachers=[unavailable_teacher()], rooms=[room("r1")])
    _, blocked = build({**base, **states(HC09="blocks")})
    _, warned = build({**base, **states(HC09="warns")})

    assert [domain.id for domain in blocked.unplaceable()] == ["g1"]
    assert warned.unplaceable() == []
    assert best_cost(warned, "g1") == 50

    placed, by_rule = solve_warns({**base, **states(HC09="warns")})
    assert placed == ["g1"]
    assert by_rule == {"HC-09": 1}


def test_hc09_apagada_no_cuesta():
    base = instance(groups=[group("g1", 1, teacher_id="t1")], teachers=[unavailable_teacher()], rooms=[room("r1")])
    _, variables = build({**base, **states(HC09="off")})

    assert best_cost(variables, "g1") == 0
    assert variables.warns.terms == []


def test_hc05_en_avisa_acepta_un_salon_chico_solo_si_no_hay_otro():
    data = instance(
        groups=[group("g1", 1, capacity=30)], rooms=[room("chico", capacity=20), room("grande", capacity=40)]
    )
    _, variables = build({**data, **states(HC05="warns")})
    windows = variables.groups["g1"].windows.values()

    assert all(set(window.rooms) == {"chico", "grande"} for window in windows)
    assert all(window.room_cost == {"chico": 50} for window in windows)
    placed, by_rule = solve_warns({**data, **states(HC05="warns")})
    assert placed == ["g1"]
    assert by_rule == {}

    solo = instance(groups=[group("g1", 1, capacity=30)], rooms=[room("chico", capacity=20)])
    _, blocked = build({**solo, **states(HC05="blocks")})
    assert [domain.id for domain in blocked.unplaceable()] == ["g1"]
    placed, by_rule = solve_warns({**solo, **states(HC05="warns")})
    assert placed == ["g1"]
    assert by_rule == {"HC-05": 1}


def test_hc05_sobrecupo_respeta_el_porcentaje():
    data = instance(
        groups=[group("g1", 1, capacity=33)],
        rooms=[room("r1", capacity=30)],
        rule_params={"capacity_overage_percent": 10},
    )
    _, variables = build({**data, **states(HC05="warns")})

    assert all(window.room_cost == {} for window in variables.groups["g1"].windows.values())
    assert variables.warns.terms == []


def test_hc10_en_avisa_usa_el_salon_de_otro_departamento_sin_prestamo():
    data = instance(groups=[group("g1", 1, department_id=D1)], rooms=[room("r1", owner_department_id=D2)])
    _, blocked = build({**data, **states(HC10="blocks")})
    _, warned = build({**data, **states(HC10="warns")})

    assert [domain.id for domain in blocked.unplaceable()] == ["g1"]
    assert warned.unplaceable() == []
    assert all(window.room_cost == {"r1": 50} for window in warned.groups["g1"].windows.values())
    placed, by_rule = solve_warns({**data, **states(HC10="warns")})
    assert placed == ["g1"]
    assert by_rule == {"HC-10": 1}


def test_hc10_s8_manda_el_estado_mas_estricto_entre_grupo_y_dueno():
    data = instance(
        groups=[group("g1", 1, department_id=D1)],
        rooms=[room("r1", owner_department_id=D2)],
        department_rule_states={D2: {"HC-10": "blocks"}, D1: {"HC-10": "warns"}},
    )
    _, variables = build({**data, **states(HC10="warns")})

    assert [domain.id for domain in variables.unplaceable()] == ["g1"]


def test_hc11_en_avisa_permite_un_salon_bloqueado_con_costo():
    data = instance(
        groups=[group("g1", 1)], rooms=[room("r1", blocks=[slot(1, "07:00", "10:00"), slot(2, "07:00", "10:00")])]
    )
    _, blocked = build({**data, **states(HC11="blocks")})
    _, warned = build({**data, **states(HC11="warns")})

    assert [domain.id for domain in blocked.unplaceable()] == ["g1"]
    assert warned.unplaceable() == []
    placed, by_rule = solve_warns({**data, **states(HC11="warns")})
    assert placed == ["g1"]
    assert by_rule == {"HC-11": 1}


def test_hc12_en_avisa_amplia_las_cantidades_de_unidades():
    """En rejillas exactas (60 min) hay una sola cantidad y no hay aviso posible; con 50 min, las dos más cercanas."""
    data = instance(campuses=[campus(block_minutes=50, day_end="10:20")], groups=[group("g1", 1)], rooms=[room("r1")])
    blocked_input = model_data({**data, **states(HC12="blocks")})
    warned_input = model_data({**data, **states(HC12="warns")})
    grid = blocked_input.grids["C1"]

    assert unit_options(blocked_input.groups["g1"], grid, blocked_input) == []
    assert unit_options(warned_input.groups["g1"], grid, warned_input) == [(1, 1), (2, 1)]
    _, variables = build({**data, **states(HC12="warns")})
    two_blocks = [option for option in variables.groups["g1"].options if sum(c for _, c in option.spread) == 2]
    assert two_blocks
    assert all(option.warn_cost == 50 for option in two_blocks)

    exact = model_data(instance(groups=[group("g1", 2)], **states(HC12="warns")))
    assert unit_options(exact.groups["g1"], exact.grids["C1"], exact) == [(2, 0)]


def test_hc12_en_avisa_dentro_de_la_tolerancia_no_cuesta():
    data = instance(
        campuses=[campus(block_minutes=50, day_end="10:20")],
        groups=[group("g1", 1)],
        weekly_hours_tolerance=10,
        **states(HC12="warns"),
    )
    parsed = model_data(data)

    assert unit_options(parsed.groups["g1"], parsed.grids["C1"], parsed) == [(1, 0), (2, 1)]


def outer_case(free: tuple[str, str], **rules: str) -> dict:
    """Campus de 07:00 a 10:00 y límite exterior de 06:00 a 11:00 (o 22:00 a 23:00 si no cabe); el docente solo
    está libre en `free`."""
    start, end = free
    unavailable = [slot(day, a, b) for day in (1, 2, 3, 4, 5) for a, b in (("00:00", start), (end, "23:59")) if a < b]

    return instance(
        campuses=[campus(days=[1], day_start="07:00", day_end="10:00")],
        groups=[group("g1", 1, teacher_id="t1")],
        teachers=[teacher("t1", unavailable=unavailable)],
        rooms=[room("r1")],
        outer_window={"day_start": "06:00", "day_end": "11:00", "days": [1, 2, 3, 4, 5]},
        **states(**rules),
    )


def test_hc04_en_avisa_sale_de_la_ventana_dentro_del_limite_exterior():
    _, warned = build(outer_case(("10:00", "11:00"), HC04="warns"))
    _, blocked = build(outer_case(("10:00", "11:00"), HC04="blocks"))

    assert [domain.id for domain in blocked.unplaceable()] == ["g1"]
    options = warned.groups["g1"].options
    assert options
    assert all(option.warn_cost == 50 for option in options)
    assert {option.windows[0].start for option in options} == {600}
    placed, by_rule = solve_warns(outer_case(("10:00", "11:00"), HC04="warns"))
    assert placed == ["g1"]
    assert by_rule == {"HC-04": 1}


def test_hc04_apagada_sale_de_la_ventana_sin_costo():
    _, variables = build(outer_case(("10:00", "11:00"), HC04="off"))

    assert best_cost(variables, "g1") == 0
    assert variables.groups["g1"].options


def test_c13_nunca_fuera_del_limite_exterior():
    for state in ("warns", "off"):
        _, variables = build(outer_case(("22:00", "23:00"), HC04=state))
        assert [domain.id for domain in variables.unplaceable()] == ["g1"]


def test_c13_un_campus_con_sabado_conserva_su_ventana():
    c = campus(days=[1, 2, 3, 4, 5, 6])
    from app.contract.rules import OuterWindow

    wide = Grid.of(model_data(instance(campuses=[c])).source.campuses[0], OuterWindow())

    assert wide.days == (1, 2, 3, 4, 5, 6)
    assert wide.start == 7 * 60
    assert wide.end == 22 * 60
    assert (wide.start - 7 * 60) % 60 == 0


def test_hc04_bloquea_conserva_las_razones_de_hoy():
    """Con HC-04 en Bloquea el campus conserva su rejilla estrecha aunque el grupo comparta campus con uno en Avisa."""
    data = instance(
        groups=[group("g1", 1, teacher_id="t1"), group("g2", 1, department_id=D2)],
        teachers=[teacher("t1", unavailable=[slot(1, "07:00", "08:00")])],
        rooms=[room("r1")],
        outer_window={"day_start": "06:00", "day_end": "11:00", "days": [1, 2, 3, 4, 5]},
        department_rule_states={D2: {"HC-04": "warns"}},
        **states(HC04="blocks"),
    )
    parsed, variables = build(data)

    assert parsed.grids["C1"].start == 6 * 60
    assert variables.groups["g1"].rejected_options == {"HC-09": 1}
    assert min(option.windows[0].start for option in variables.groups["g1"].options) >= 7 * 60
    assert min(option.windows[0].start for option in variables.groups["g2"].options) == 6 * 60


def test_v1_sin_estados_el_dominio_es_el_de_hoy():
    parsed = ModelData.of(parse_input(json.loads((fixtures_dir() / "v1" / "medium" / "input.json").read_text())))

    assert all(parsed.grids[code] == parsed.windows[code] for code in parsed.grids)


def _window() -> _Window:
    return _Window("g1", None, 1, 7 * 60, 8 * 60, "chico", False, [0], 1)


def test_fase_b_no_introduce_avisos_nuevos():
    """Un salón con aviso HC-05 no se ofrece en `_fitting` aunque quepa en lo demás."""
    data = model_data(
        instance(
            groups=[group("g1", 1, capacity=30)],
            rooms=[room("chico", capacity=20), room("grande", capacity=40)],
            **states(HC05="warns"),
        )
    )
    window = _window()

    assert _fitting(data, window) == ["grande"]


def test_fase_b_conserva_el_salon_actual_aunque_tenga_aviso():
    from app.model.room_model import _candidates
    from app.model.score import SoftScorer

    data = model_data(
        instance(
            groups=[group("g1", 1, capacity=30)],
            rooms=[room("chico", capacity=20), room("grande", capacity=40)],
            **states(HC05="warns"),
        )
    )
    window = _window()
    scorer = SoftScorer(data.source)

    assert "chico" in _candidates(data, scorer, window, set(), {}, _fitting(data, window))


def test_hc05_en_avisa_el_grupo_no_usa_el_conjunto_de_salones():
    data = instance(groups=[group("g1", 1)], rooms=[room("r1")], **states(HC05="warns"))
    _, pooled = build(data, DomainOptions())

    assert pooled.groups["g1"].pool is None
    _, plain = build(instance(groups=[group("g1", 1)], rooms=[room("r1")]), DomainOptions())
    assert plain.groups["g1"].pool is not None


def shared_pool_case(**rules: str) -> dict:
    return instance(
        campuses=[campus(days=[1, 2], day_start="08:00", day_end="10:00")],
        groups=[group("g1", 1), group("g3", 1), group("g2", 1, department_id=D2)],
        rooms=[room("r1")],
        outer_window={"day_start": "06:00", "day_end": "11:00", "days": [1, 2, 3]},
        department_rule_states={D2: {"HC-04": "warns"}},
        **states(**rules),
    )


def test_hc04_en_avisa_o_apagada_el_grupo_no_usa_el_conjunto_de_salones():
    """Con rejilla ancha (otro departamento en Avisa) y HC-04 que no Bloquea, el grupo no comparte conjunto: sus
    bloques no son los del campus."""
    for state in ("warns", "off"):
        data = shared_pool_case(HC04="blocks")
        data["department_rule_states"] = {DEPARTMENT: {"HC-04": state}, D2: {"HC-04": "warns"}}
        _, variables = build(data, DomainOptions())
        assert variables.groups["g1"].pool is None


def test_hc04_bloquea_en_campus_ancho_comparte_conjunto_y_queda_en_su_ventana():
    parsed, variables = build(shared_pool_case(HC04="blocks"), DomainOptions())
    options = variables.groups["g1"].options

    assert parsed.grids["C1"].start == 6 * 60
    assert variables.groups["g1"].pool is not None
    assert options
    assert all(
        window.start >= 8 * 60 and window.start + 60 <= 10 * 60 and window.day in (1, 2)
        for option in options
        for window in option.windows
    )
