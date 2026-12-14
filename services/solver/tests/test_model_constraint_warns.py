"""HC-03 y HC-06 con variable de violación (Avisa) y HC-08 como aviso de entrada (RC-01, RC-02; tarea 6e)."""

from ortools.sat.python import cp_model

from app.contract import SOFT_RULES, parse_input
from app.contract.input import SessionKind
from app.model.constraints import add_hard_constraints, input_problems
from app.model.data import ModelData
from app.model.objective import add_objective
from app.model.score import SoftScorer
from app.model.solution import sessions_of
from app.model.variables import DomainOptions, build_variables
from tests.instances import campus, group, instance, model_data, room, session, teacher

EXACT = DomainOptions(pool_rooms=False, all_tiers=True)
D1, D2 = "d001", "d002"
COHORT = "plan:p001:1:C1"
ONE_SLOT = [campus(days=[1], day_end="08:00")]


def solve(data: dict) -> tuple[list[str], dict[str, int]]:
    """Programa lo que se pueda (a lo más una opción por grupo) y devuelve los programados y los avisos por regla."""
    model_input = model_data(data)
    model = cp_model.CpModel()
    variables = build_variables(model, model_input, EXACT)
    add_hard_constraints(model, variables, model_input, relaxed=True)
    model.maximize(
        1000 * sum(option.literal for domain in variables.groups.values() for option in domain.options)
        - variables.warns.expression()
    )
    solver = cp_model.CpSolver()
    assert solver.solve(model) in (cp_model.OPTIMAL, cp_model.FEASIBLE)
    placed = [
        group_id
        for group_id, domain in variables.groups.items()
        if any(solver.boolean_value(option.literal) for option in domain.options)
    ]

    return placed, variables.warns.by_rule(solver)


def cohort_pair(**overrides) -> dict:
    return instance(
        campuses=ONE_SLOT,
        groups=[
            group("g1", 1, cohorts=[COHORT], department_id=D1),
            group("g2", 1, cohorts=[COHORT], department_id=overrides.pop("second_department", D1)),
        ],
        rooms=[room("r1"), room("r2")],
        version=2,
        **overrides,
    )


def test_hc03_en_avisa_permite_el_empalme_de_la_cohorte_con_costo():
    placed, by_rule = solve(cohort_pair(rule_states={"HC-03": "blocks"}))
    assert len(placed) == 1
    assert by_rule == {}

    placed, by_rule = solve(cohort_pair(rule_states={"HC-03": "warns"}))
    assert sorted(placed) == ["g1", "g2"]
    assert by_rule == {"HC-03": 1}


def test_hc03_apagada_deja_el_empalme_sin_costo():
    placed, by_rule = solve(cohort_pair(rule_states={"HC-03": "off"}))

    assert sorted(placed) == ["g1", "g2"]
    assert by_rule == {}


def test_hc03_el_departamento_mas_estricto_gana_en_la_cohorte():
    data = cohort_pair(
        second_department=D2,
        rule_states={"HC-03": "warns"},
        department_rule_states={D2: {"HC-03": "blocks"}},
    )
    placed, by_rule = solve(data)

    assert len(placed) == 1
    assert by_rule == {}


def test_hc03_en_avisa_el_hueco_de_sc01_deja_de_ser_exclusivo():
    """Con HC-03 en Avisa dos grupos de la cohorte pueden empalmarse y el hueco de SC-01 ya no los trata como
    exclusivos: el objetivo coincide con `SoftScorer` sobre la salida (g1 y g2 empalmados a las 09:00, f a las
    07:00: una hora de hueco, 10 con peso 10)."""
    fijo = group("f", 1, cohorts=[COHORT], movable=False, fixed_sessions=[session(1, "07:00", "08:00")])
    data = instance(
        campuses=[campus(days=[1], day_end="11:00")],
        groups=[fijo, group("g1", 1, cohorts=[COHORT]), group("g2", 1, cohorts=[COHORT])],
        rooms=[room("r1"), room("r2")],
        version=2,
        rule_states={"HC-03": "warns"},
        soft_weights={rule: 10 if rule == "SC-01" else 0 for rule in SOFT_RULES},
    )
    source = parse_input(data)
    model_input = ModelData.of(source)
    assert not model_input.active("HC-03", model_input.cohort_departments.get(COHORT, ()))

    model = cp_model.CpModel()
    variables = build_variables(model, model_input, EXACT)
    add_hard_constraints(model, variables, model_input)
    objective = add_objective(model, variables, model_input, scope={"f", "g1", "g2"})
    for group_id in ("g1", "g2"):
        domain = variables.groups[group_id]
        wanted = [o for o in domain.options if {(w.day, w.start) for w in o.windows} == {(1, 9 * 60)}]
        assert len(wanted) == 1
        model.add(wanted[0].literal == 1)
    model.minimize(objective.expression())
    solver = cp_model.CpSolver()
    solver.parameters.num_workers = 1
    assert solver.solve(model) == cp_model.OPTIMAL

    sessions = sessions_of(solver, variables, model_input)
    expected = SoftScorer(source).score(sessions).by_rule["SC-01"]
    assert expected == objective.by_rule(solver)["SC-01"] == 10


def test_hc06_en_avisa_conserva_las_horas_de_practica_en_la_salida():
    data = lab_instance("warns")
    model_input = model_data(data)
    model = cp_model.CpModel()
    variables = build_variables(model, model_input, EXACT)
    add_hard_constraints(model, variables, model_input, relaxed=True)
    placed = sum(option.literal for domain in variables.groups.values() for option in domain.options)
    model.maximize(1000 * placed - variables.warns.expression())
    solver = cp_model.CpSolver()
    assert solver.solve(model) in (cp_model.OPTIMAL, cp_model.FEASIBLE)

    sessions = sessions_of(solver, variables, model_input)
    assert sum(1 for s in sessions if s.kind == SessionKind.PRACTICE) == 1


def test_hc03_en_avisa_un_fijo_de_la_cohorte_cuesta_en_vez_de_rechazar():
    fijo = group("fijo", 1, cohorts=[COHORT], movable=False, fixed_sessions=[session(1, "07:00", "08:00")])
    data = instance(
        campuses=ONE_SLOT,
        groups=[fijo, group("g1", 1, cohorts=[COHORT])],
        rooms=[room("r1")],
        version=2,
        rule_states={"HC-03": "warns"},
    )
    placed, by_rule = solve(data)
    assert placed == ["g1"]
    assert by_rule == {"HC-03": 1}

    placed, _ = solve({**data, "rule_states": {"HC-03": "blocks"}})
    assert placed == []


def lab_instance(state: str) -> dict:
    return instance(
        campuses=ONE_SLOT,
        groups=[group("g1", 1, needs_lab=True, practice_hours=1)],
        rooms=[room("aula")],
        version=2,
        rule_states={"HC-06": state},
    )


def test_hc06_en_avisa_acepta_la_practica_en_un_aula_con_costo():
    placed, by_rule = solve(lab_instance("blocks"))
    assert placed == []

    placed, by_rule = solve(lab_instance("warns"))
    assert placed == ["g1"]
    assert by_rule == {"HC-06": 1}


def test_hc06_en_avisa_no_comete_si_hay_laboratorio():
    data = lab_instance("warns")
    data["rooms"] = [room("aula"), room("lab", type="laboratorio")]
    placed, by_rule = solve(data)

    assert placed == ["g1"]
    assert by_rule == {}


def test_hc06_apagada_no_pide_laboratorio():
    placed, by_rule = solve(lab_instance("off"))

    assert placed == ["g1"]
    assert by_rule == {}


def hours_instance(**overrides) -> dict:
    return instance(
        groups=[group("g1", 2, teacher_id="t1")],
        teachers=[teacher("t1", remaining_hours=1)],
        rooms=[room("r1")],
        version=2,
        **overrides,
    )


def test_hc08_bloquea_reporta_dura_y_avisa_reporta_aviso():
    blocked = input_problems(model_data(hours_instance(rule_states={"HC-08": "blocks"})))
    assert [(problem.rule, problem.group_ids) for problem in blocked.hard] == [("HC-08", ["g1"])]
    assert blocked.warnings == []
    assert blocked.hard[0].message == "El docente suma 2 h y su límite es 1 h: se pasa por 1 h."

    warned = input_problems(model_data(hours_instance(rule_states={"HC-08": "warns"})))
    assert warned.hard == []
    assert [(warning.rule, warning.group_ids, warning.teacher_id) for warning in warned.warnings] == [
        ("HC-08", ["g1"], "t1")
    ]
    assert warned.warnings[0].message == "El docente suma 2 h y su límite es 1 h: se pasa por 1 h."

    off = input_problems(model_data(hours_instance(rule_states={"HC-08": "off"})))
    assert off.hard == []
    assert off.warnings == []


def test_hc08_cada_grupo_usa_su_departamento():
    data = instance(
        groups=[group("g1", 1, teacher_id="t1", department_id=D1), group("g2", 1, teacher_id="t1", department_id=D2)],
        teachers=[teacher("t1", remaining_hours=1)],
        rooms=[room("r1")],
        version=2,
        rule_states={"HC-08": "off"},
        department_rule_states={D1: {"HC-08": "blocks"}, D2: {"HC-08": "warns"}},
    )
    problems = input_problems(model_data(data))

    assert [problem.group_ids for problem in problems.hard] == [["g1"]]
    assert [warning.group_ids for warning in problems.warnings] == [["g2"]]


def test_hc07_y_hc13_solo_viajan_en_el_contrato():
    data = instance(
        groups=[group("g1", 1)],
        rooms=[room("r1")],
        version=2,
        rule_states={"HC-07": "blocks", "HC-13": "blocks"},
    )
    problems = input_problems(model_data(data))

    assert problems.hard == []
    assert problems.warnings == []
