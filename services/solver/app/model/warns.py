"""Los avisos en el objetivo lexicográfico (PS-10 ampliado; spec de choques configurables §5.5).

Una regla en `Avisa` no recorta el dominio: deja cometerla con un costo. El orden es: grupos programados, luego avisos
(`peso * unidades`), luego el nivel del patrón y al final las SC. `WarnLedger` junta los términos de aviso que las
reglas van agregando al armar el modelo; `Scales` da los pesos que mantienen ese orden en una sola función objetivo.
Sin avisos, `Scales` es el de siempre (`per_group = tiers_bound + 1`).
"""

from collections import Counter
from dataclasses import dataclass, field
from typing import TYPE_CHECKING

from ortools.sat.python import cp_model

if TYPE_CHECKING:
    from .variables import Variables


@dataclass
class WarnTerm:
    """Una expresión de unidades violadas de una regla, con su peso."""

    rule: str
    weight: int
    coefficient: int
    expression: cp_model.LinearExprT
    #: Cota superior de la expresión (cuántas unidades puede violar como mucho).
    ub: int


@dataclass
class WarnLedger:
    terms: list[WarnTerm] = field(default_factory=list)

    def add(
        self,
        rule: str,
        weight: int,
        expression: cp_model.LinearExprT,
        ub: int,
        coefficient: int = 1,
    ) -> None:
        """Agrega un término; con peso, cota o coeficiente cero no cuesta nada y no se guarda."""
        if weight == 0 or ub == 0 or coefficient == 0:
            return
        self.terms.append(WarnTerm(rule, weight, coefficient, expression, ub))

    def expression(self) -> cp_model.LinearExprT:
        """La suma de `peso * coeficiente * expresión`."""
        return cp_model.LinearExpr.weighted_sum(
            [term.expression for term in self.terms], [term.weight * term.coefficient for term in self.terms]
        )

    def bound(self) -> int:
        return sum(term.weight * term.coefficient * term.ub for term in self.terms)

    def by_rule(self, solver: cp_model.CpSolver) -> dict[str, int]:
        """Las unidades violadas por regla en la solución (sin el peso)."""
        units: Counter[str] = Counter()
        for term in self.terms:
            units[term.rule] += term.coefficient * round(solver.value(term.expression))

        return {rule: count for rule, count in units.items() if count}


@dataclass(frozen=True)
class Scales:
    """Los factores de la función objetivo: `per_group * programados - (per_warn * avisos + niveles)`."""

    tiers_bound: int
    warn_bound: int

    @property
    def per_warn(self) -> int:
        return self.tiers_bound + 1

    @property
    def per_group(self) -> int:
        return self.warn_bound * self.per_warn + self.tiers_bound + 1

    @staticmethod
    def of(variables: "Variables") -> "Scales":
        """Con la suma de los niveles más altos de cada grupo (como antes) y la cota de los avisos."""
        tiers_bound = sum(
            max((option.tier for option in domain.options), default=0) for domain in variables.groups.values()
        )

        return Scales(tiers_bound, variables.warns.bound())
