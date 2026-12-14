"""Los avisos en el objetivo lexicográfico (PS-10 ampliado; `warns.py`).

Mientras las reglas en Avisa no agreguen sus propios términos (6d), `add_manual_warn` los agrega a mano sobre el
modelo recién armado: así se prueba la infraestructura (escalas, orden y los cuatro sitios del objetivo).
"""

import json

import pytest
from ortools.sat.python import cp_model

from app.contract import parse_input
from app.model import search as search_module
from app.model import solve as solve_module
from app.model.constraints import add_hard_constraints
from app.model.data import ModelData
from app.model.search import lns
from app.model.solve import _alone
from app.model.variables import DomainOptions, Option, Variables, build_variables
from app.model.warns import Scales, WarnLedger
from tests.conftest import fixtures_dir
from tests.instances import campus, group, instance, model_data, room, slot, teacher


def add_manual_warn(variables: Variables, rule: str, weight: int, pick) -> None:
    """Un aviso de una unidad en cada opción que cumple `pick(option)`."""
    for domain in variables.groups.values():
        for option in domain.options:
            if pick(option):
                variables.warns.add(rule, weight, option.literal, 1)


def patched_build(monkeypatch, module, rule: str, weight: int, pick) -> None:
    real = module.build_variables

    def build(*args, **kwargs):
        variables = real(*args, **kwargs)
        add_manual_warn(variables, rule, weight, pick)

        return variables

    monkeypatch.setattr(module, "build_variables", build)


def one_group(hours: int = 1, **campus_overrides):
    return model_data(
        instance(
            campuses=[campus(days=[1], day_end="09:00", **campus_overrides)],
            groups=[group("g1", hours)],
            rooms=[room("r1")],
        )
    )


def test_ps10_sin_avisos_las_escalas_son_las_de_hoy():
    scales = Scales(tiers_bound=7, warn_bound=0)

    assert scales.per_group == 8
    assert scales.per_warn == 8


def test_ps10_los_avisos_valen_menos_que_un_grupo_y_mas_que_el_nivel():
    scales = Scales(tiers_bound=7, warn_bound=100)

    assert scales.per_group == 100 * 8 + 7 + 1 == 808
    assert 1 * scales.per_warn < scales.per_group
    assert scales.per_warn > 7


def test_un_grupo_con_aviso_se_prefiere_a_uno_sin_horario(monkeypatch):
    """PS-10: dos grupos del mismo docente y una sola hora; todo horario comete el aviso. Programar uno con aviso vale
    más que no programar ninguno (`per_group` incluye la cota de los avisos), aunque el aviso pese mucho."""
    patched_build(monkeypatch, search_module, "HC-09", 1000, lambda option: True)
    data = model_data(
        instance(
            campuses=[campus(days=[1], day_end="08:00")],
            groups=[group("g1", 1, teacher_id="t1"), group("g2", 1, teacher_id="t1")],
            teachers=[teacher("t1")],
            rooms=[room("r1"), room("r2")],
        )
    )

    result = lns(data, time_limit=5, seed=1)

    assert len(result.sessions) == 1
    assert len(result.unplaced) == 1


def test_el_motor_evita_el_aviso_si_hay_otra_salida(monkeypatch):
    """HC-09 en Avisa: de dos horas posibles, elige la que no comete el aviso."""
    patched_build(monkeypatch, search_module, "HC-09", 50, lambda option: option.block == 0)

    result = lns(one_group(), time_limit=5, seed=1)

    assert [session.starts_at for session in result.all_sessions] == ["08:00"]


def test_el_peso_cero_apaga_el_costo():
    ledger = WarnLedger()
    ledger.add("HC-09", 0, 1, 1)
    ledger.add("HC-09", 50, 1, 0)

    assert ledger.terms == []
    assert ledger.bound() == 0


def test_los_avisos_van_encima_del_nivel_del_patron():
    """Un grupo cuyo nivel 0 comete un aviso y el nivel 1 no, elige el nivel 1 (spec §10)."""
    data = model_data(
        instance(
            campuses=[campus(days=[1, 2], day_end="09:00")],
            groups=[group("g1", 2)],
            rooms=[room("r1")],
        )
    )
    model = cp_model.CpModel()
    variables = build_variables(model, data, DomainOptions(all_tiers=True))
    add_hard_constraints(model, variables, data, relaxed=True)
    add_manual_warn(variables, "HC-09", 50, lambda option: option.tier == 0)
    options = [option for domain in variables.groups.values() for option in domain.options]
    assert {option.tier for option in options} >= {0, 1}
    scales = Scales.of(variables)
    model.maximize(
        scales.per_group * sum(o.literal for o in options)
        - scales.per_warn * variables.warns.expression()
        - cp_model.LinearExpr.weighted_sum([o.literal for o in options], [o.tier for o in options])
    )
    solver = cp_model.CpSolver()

    assert solver.solve(model) == cp_model.OPTIMAL
    chosen: list[Option] = [o for o in options if solver.boolean_value(o.literal)]
    assert chosen[0].tier > 0
    assert variables.warns.by_rule(solver) == {}


def test_los_avisos_van_encima_de_las_sc(monkeypatch):
    """Con el mismo nivel, la solución sin aviso gana aunque la otra sea mejor en las SC."""
    data = one_group()
    plain = _alone(data, search_module.Search(), "g1", {"d001"}, _later(), 5, search_module.SearchLimits(), 1)
    assert plain[0] == "placed"
    free = _alone_start(data)

    patched_build(monkeypatch, solve_module, "HC-09", 50, lambda option: option.block == _block_of(free))
    avoided = _alone_start(data)

    assert avoided != free


def _later() -> float:
    import time

    return time.perf_counter() + 10


def _alone_start(data: ModelData) -> str:
    search = search_module.Search()
    _alone(data, search, "g1", {"d001"}, _later(), 5, search_module.SearchLimits(), 1)

    return search.sessions["g1"][0].starts_at


def _block_of(start: str) -> int:
    return 0 if start == "07:00" else 1


def test_las_escalas_caben_en_64_bits():
    data = ModelData.of(
        parse_input(json.loads((fixtures_dir() / "v1" / "department-multicampus" / "input.json").read_text()))
    )
    model = cp_model.CpModel()
    variables = build_variables(model, data, DomainOptions(all_tiers=True))
    add_manual_warn(variables, "HC-09", 100, lambda option: True)

    assert Scales.of(variables).per_group < 2**62


def test_by_rule_cuenta_unidades_sin_el_peso():
    data = one_group()
    model = cp_model.CpModel()
    variables = build_variables(model, data, DomainOptions())
    add_hard_constraints(model, variables, data, relaxed=True)
    add_manual_warn(variables, "HC-09", 50, lambda option: True)
    options = [option for domain in variables.groups.values() for option in domain.options]
    model.add(sum(o.literal for o in options) == 1)
    solver = cp_model.CpSolver()

    assert solver.solve(model) in (cp_model.OPTIMAL, cp_model.FEASIBLE)
    assert variables.warns.by_rule(solver) == {"HC-09": 1}


@pytest.mark.parametrize("module", [search_module, solve_module])
def test_sin_avisos_el_ledger_queda_vacio(module):
    model = cp_model.CpModel()
    variables = module.build_variables(model, one_group())

    assert variables.warns.terms == []
    assert Scales.of(variables).per_group == Scales.of(variables).tiers_bound + 1


def _three_days():
    """Un grupo de 2 horas en tres días: nivel 0 = días 1 y 2, nivel 1 = 1 y 3 o 2 y 3 (`pattern.py`)."""
    return model_data(
        instance(
            campuses=[campus(days=[1, 2, 3], day_end="09:00")],
            groups=[group("g1", 2, teacher_id="t1")],
            teachers=[teacher("t1", preferred=[slot(1, "07:00", "08:00"), slot(2, "07:00", "08:00")])],
            rooms=[room("r1")],
            soft_weights={"SC-04": 4},
        )
    )


def test_ps10_together_elige_el_nivel_sin_aviso_y_la_segunda_resolucion_no_lo_empeora(monkeypatch):
    """`_together`: el nivel 0 comete el aviso y además es el que prefiere el docente (SC-04). La primera resolución
    elige el nivel 1; la segunda, que minimiza las SC con `tiers <=`, solo lo deja en el nivel 0 si la cota de
    avisos falta."""
    patched_build(monkeypatch, solve_module, "HC-09", 50, lambda option: option.tier == 0)
    search = search_module.Search()

    solve_module._together(
        _three_days(), search, {"g1"}, _later(), search_module.SearchLimits(), 1, DomainOptions(all_tiers=True)
    )

    assert search.tiers == {"g1": 1}


def test_ps10_improve_step_prefiere_quitar_el_aviso_al_bajar_el_nivel(monkeypatch):
    """`_improve_step`: el grupo está en el nivel 1; bajar al 0 le quitaría un nivel pero cometería el aviso. Los
    avisos van antes que el nivel, así que se queda en el 1."""
    import time

    from app.contract.output import ProposedSession

    patched_build(monkeypatch, search_module, "HC-09", 50, lambda option: option.tier == 0)
    placed = [
        ProposedSession(
            group_id="g1", day=day, starts_at="09:00", ends_at="10:00", room_id="r1", kind="teoria", changed=True
        )
        for day in (1, 3)
    ]
    search = search_module.Search(sessions={"g1": placed}, chosen={"g1": (((1, 1), (3, 1)), 0)}, tiers={"g1": 1})

    step = search_module._improve_step(
        _three_days(),
        search,
        {"g1"},
        {"g1"},
        time.perf_counter() + 5,
        1.0,
        search_module.SearchLimits(workers=1),
        seed=3,
    )

    assert step.sessions is not None
    assert step.tiers == {"g1": 1}
