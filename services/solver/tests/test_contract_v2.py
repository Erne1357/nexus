"""Contrato v2: estados de los choques, pesos de aviso, parámetros y ventana exterior (RC-01 a RC-03)."""

import copy
from typing import Any

import pytest

from app.contract import ContractError, RuleState, parse_input, parse_output, to_dict

from .conftest import fixture_files, load


def _with(data: dict[str, Any], **changes: Any) -> dict[str, Any]:
    return {**copy.deepcopy(data), **changes}


def test_acepta_la_version_1_y_la_2(tiny_input):
    parse_input({**tiny_input, "version": 1})
    parse_input({**tiny_input, "version": 2})

    with pytest.raises(ContractError) as error:
        parse_input({**tiny_input, "version": 3})

    assert "se soporta 1 o 2" in str(error.value)


def test_una_entrada_v1_deriva_los_estados_de_hard_rules(tiny_input):
    data = parse_input(tiny_input)
    assert data.base_state("HC-05") is RuleState.BLOCKS

    tiny_input["hard_rules"].remove("HC-05")
    assert parse_input(tiny_input).base_state("HC-05") is RuleState.OFF


def test_rc01_los_estados_de_v2_mandan_sobre_hard_rules(tiny_input):
    data = parse_input(_with(tiny_input, rule_states={"HC-05": "warns"}))

    assert "HC-05" in data.hard_rules
    assert data.base_state("HC-05") is RuleState.WARNS


def test_rc02_el_departamento_mas_estricto_manda(tiny_input):
    data = parse_input(
        _with(
            tiny_input,
            rule_states={"HC-09": "warns"},
            department_rule_states={"d1": {"HC-09": "off"}, "d2": {"HC-09": "blocks"}},
        )
    )

    assert data.state_of("HC-09", ["d1"]) is RuleState.OFF
    assert data.state_of("HC-09", ["d1", "d2"]) is RuleState.BLOCKS
    assert data.state_of("HC-09") is RuleState.WARNS
    # Un departamento sin excepción hereda la base.
    assert data.state_of("HC-09", ["d3"]) is RuleState.WARNS


def test_rc03_hc01_y_hc02_no_admiten_avisa(tiny_input):
    with pytest.raises(ContractError) as base:
        parse_input(_with(tiny_input, rule_states={"HC-01": "warns"}))
    assert "rule_states.HC-01" in str(base.value)

    with pytest.raises(ContractError) as department:
        parse_input(_with(tiny_input, department_rule_states={"d1": {"HC-02": "warns"}}))
    assert "HC-02" in str(department.value)

    parse_input(_with(tiny_input, rule_states={"HC-01": "off", "HC-02": "blocks"}))


def test_peso_de_aviso_de_fabrica_50_y_tope_100(tiny_input):
    assert parse_input(tiny_input).warn_weight("HC-09") == 50
    assert parse_input(_with(tiny_input, warn_weights={"HC-09": 7})).warn_weight("HC-09") == 7

    with pytest.raises(ContractError) as error:
        parse_input(_with(tiny_input, warn_weights={"HC-09": 101}))
    assert "entre 0 y 100" in str(error.value)


def test_ventana_exterior_y_parametros_de_fabrica(tiny_input):
    data = parse_input(tiny_input)
    assert data.outer_window is None
    assert data.rule_params.capacity_overage_percent == 0
    assert data.rule_params.practice_space_types == ["laboratorio", "taller", "sala_computo"]

    window = parse_input(_with(tiny_input, outer_window={})).outer_window
    assert (window.day_start, window.day_end, window.days) == ("07:00", "22:00", [1, 2, 3, 4, 5])


def test_la_salida_acepta_avisos_y_los_omite_si_vienen_vacios(tiny_output):
    tiny_output["warnings"] = []
    assert "warnings" not in to_dict(parse_output(tiny_output))

    warning = {"rule": "HC-09", "group_ids": ["g1"], "message": "Fuera de la ventana"}
    tiny_output["status"] = "optimal"
    tiny_output["hard_violations"] = []
    tiny_output["warnings"] = [warning]
    assert to_dict(parse_output(tiny_output))["warnings"] == [warning]

    tiny_output["hard_violations"] = [warning]
    with pytest.raises(ContractError):
        parse_output(tiny_output)


@pytest.mark.parametrize("version", ["v1", "v2"])
def test_los_fixtures_de_las_dos_versiones_vuelven_a_su_json_exacto(version):
    inputs, outputs = fixture_files("input", version), fixture_files("output", version)
    assert inputs
    assert outputs

    for path in inputs:
        assert to_dict(parse_input(load(path))) == load(path)
    for path in outputs:
        assert to_dict(parse_output(load(path))) == load(path)
