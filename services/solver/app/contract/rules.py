"""Estados de los choques y sus parámetros, contrato v2 (RC-01 a RC-03).

Un choque está en `blocks` (Bloquea), `warns` (Avisa) o `off` (Apagado). Una entrada v1 no trae estados: su estado se
deriva de `hard_rules` (`blocks` si la lista la trae, `off` si no).
"""

from enum import StrEnum

from pydantic import Field, field_validator

from .fields import ContractModel, NonEmptyStr, Time, Weekday, bounded_int, check_ends_after, enum_of

DEFAULT_WARN_WEIGHT = 50
DEFAULT_PRACTICE_SPACE_TYPES = ["laboratorio", "taller", "sala_computo"]

#: Choques físicos (HC-01 y HC-02): no admiten `warns`.
PHYSICAL_RULES = ("HC-01", "HC-02")


class RuleState(StrEnum):
    BLOCKS = "blocks"
    WARNS = "warns"
    OFF = "off"

    @property
    def rank(self) -> int:
        return {"blocks": 2, "warns": 1, "off": 0}[self.value]

    @staticmethod
    def strictest(*states: "RuleState") -> "RuleState":
        """El más estricto (Bloquea > Avisa > Apagado); sin estados, Apagado."""
        return max(states, key=lambda state: state.rank, default=RuleState.OFF)


RuleStateField = enum_of(RuleState)


class OuterWindow(ContractModel):
    """Límite exterior de HC-04 (art. 157): de fábrica de 07:00 a 22:00, de lunes a viernes."""

    day_start: Time = "07:00"
    day_end: Time = "22:00"
    days: list[Weekday] = Field(default_factory=lambda: [1, 2, 3, 4, 5])

    @field_validator("day_end")
    @classmethod
    def _ordered(cls, value: str, info) -> str:
        return check_ends_after(info.data.get("day_start"), value)

    @field_validator("days")
    @classmethod
    def _days(cls, value: list[int]) -> list[int]:
        if not value or value != sorted(set(value)):
            raise ValueError("debe traer días distintos en orden ascendente")

        return value


class RuleParams(ContractModel):
    """Parámetros ya resueltos de los choques: sobrecupo de HC-05 y tipos de espacio que cuentan en HC-06."""

    capacity_overage_percent: bounded_int(0, 100) = 0
    practice_space_types: list[NonEmptyStr] = Field(default_factory=lambda: list(DEFAULT_PRACTICE_SPACE_TYPES))
