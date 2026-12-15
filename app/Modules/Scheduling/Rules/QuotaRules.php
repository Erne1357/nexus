<?php

namespace App\Modules\Scheduling\Rules;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\AcademicLoad\Enums\AgreementKind;
use App\Modules\AcademicLoad\Enums\AgreementStatus;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\AcademicLoad\Rules\AgreementRules;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Models\Group;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OutOfBoundsException;

/**
 * HC-07 (reglas-de-negocio.md, "Cupos por carrera"): la suma de los cupos de un grupo más los lugares que apartan sus
 * propuestas vivas de grupo compartido no pasa su capacidad; una propuesta aparta sus lugares desde que se propone
 * (confirmado el 8 de noviembre de 2026). Los lugares de cada cupo van de 1 a 999, como los de un acuerdo.
 *
 * La base solo cuida los cupos (el trigger diferible de `group_quotas`); las propuestas viven en
 * `interdepartmental_agreements`, así que lo apartado (heldSeats) se revisa aquí, con el grupo bloqueado (FOR UPDATE)
 * por quien llama. Toda Action que propone, acepta, retira o reparte cupos toma ese candado, así que la suma no cambia
 * entre la lectura y el commit. Rechazar o cancelar solo libera lugares, así que no lo necesita.
 */
final class QuotaRules
{
    public const int MAX_SEATS = AgreementRules::MAX_SEATS;

    public function __construct(private readonly LoadEditability $editability) {}

    /**
     * RC-01: HC-07 rechaza solo en Bloquea, con el departamento que imparte el grupo. En Avisa o Apagado la escritura
     * pasa y el validador deja el aviso (o nada). Se lee la configuración en cada llamada (RuleConfig es scoped).
     */
    public function blocksQuotas(Group $group): bool
    {
        return $this->blocksQuotasIn($group->teachingDepartmentId());
    }

    /**
     * Lo mismo para el departamento que imparte, cuando el grupo todavía no existe (armar paralelos).
     */
    public function blocksQuotasIn(string $departmentId): bool
    {
        return app(RuleConfig::class)->blocks('HC-07', [$departmentId]);
    }

    /**
     * HC-07: los lugares que caben en el grupo: su capacidad más el sobrecupo permitido
     * (`scheduling.quota_overbooking_pct`, 0 de fábrica).
     */
    public function capacityLimit(Group $group): int
    {
        return $this->limitOf($group->capacity);
    }

    /**
     * Lo mismo para una capacidad que todavía no es de un grupo (el grupo nuevo de un arreglo de paralelos).
     */
    public function limitOf(int $capacity): int
    {
        return intdiv($capacity * (100 + $this->overbookingPct('scheduling.quota_overbooking_pct')), 100);
    }

    /**
     * HC-13 (RC-01): la ausencia de oferta rechaza solo en Bloquea, con el departamento que imparte el grupo.
     */
    public function blocksOffering(Group $group): bool
    {
        return app(RuleConfig::class)->blocks('HC-13', [$group->teachingDepartmentId()]);
    }

    /**
     * El sobrecupo permitido, en porcentaje; 0 si el parámetro no está declarado.
     */
    public function overbookingPct(string $key): int
    {
        try {
            return max(0, (int) app(RuleConfig::class)->param($key));
        } catch (OutOfBoundsException) {
            return 0;
        }
    }

    /**
     * Relaja en esta transacción el trigger de HC-07 de la base (`nexus.hc07_enforce = off`, local a la transacción)
     * cuando PHP ya es quien decide: HC-07 no está en Bloquea para el departamento que imparte, o hay sobrecupo
     * permitido (PHP validó el tope con `capacityLimit()`). Con Bloquea y 0 % el trigger queda activo como red de
     * seguridad contra carreras. Se llama dentro de la transacción de la Action, con el grupo ya bloqueado. El cupo
     * dueño nunca se relaja. Es la fase expand de ADR-0033; el trigger se retira en un contract posterior.
     */
    public function relaxDatabaseCheck(Group $group): void
    {
        $this->relaxDatabaseCheckIn($group->teachingDepartmentId());
    }

    /**
     * Lo mismo con el departamento que imparte, para quien arma grupos nuevos dentro de su transacción.
     */
    public function relaxDatabaseCheckIn(string $departmentId): void
    {
        if (! $this->blocksQuotasIn($departmentId) || $this->overbookingPct('scheduling.quota_overbooking_pct') > 0) {
            DB::select("select set_config('nexus.hc07_enforce', 'off', true)");
        }
    }

    /**
     * Relaja en esta transacción el trigger de HC-07 de la base porque la suma de los cupos no sube: un grupo que quedó
     * sobre su capacidad (HC-07 estuvo en Avisa o con sobrecupo) puede bajar o mover lugares sin empeorar, y el trigger,
     * que rechaza toda suma mayor a la capacidad, no lo dejaría (supuesto por confirmar, el mismo de SetGroupQuotas).
     */
    public function relaxDatabaseCheckNotGrowing(): void
    {
        DB::select("select set_config('nexus.hc07_enforce', 'off', true)");
    }

    /**
     * Los cupos (`$total`) y lo que apartan las propuestas (`$held`) caben en el límite del grupo (HC-07, RC-01: solo
     * con Bloquea).
     *
     * @throws ValidationException
     */
    public function ensureWithinCapacity(Group $group, int $total, int $held = 0): void
    {
        if ($this->blocksQuotas($group) && $total + $held > $this->capacityLimit($group)) {
            throw $this->overCapacity($total, $this->capacityLimit($group), held: $held);
        }
    }

    /**
     * Los lugares que apartan las propuestas vivas (propuestas, todavía sin decidir) de grupo compartido del grupo. Las
     * aceptadas ya son cupos y las rechazadas o canceladas no apartan nada. Se lee con el grupo ya bloqueado.
     */
    public function heldSeats(Group $group): int
    {
        return (int) InterdepartmentalAgreement::query()
            ->where('kind', AgreementKind::SharedGroup->value)
            ->where('group_id', $group->getKey())
            ->where('status', AgreementStatus::Proposed->value)
            ->sum('max_seats');
    }

    /**
     * Al proponer: lo repartido y lo apartado por las demás propuestas (`$taken`) más los lugares de la nueva caben en
     * la capacidad.
     *
     * @throws ValidationException
     */
    public function ensureProposalFits(Group $group, int $taken, int $seats): void
    {
        $capacity = $this->capacityLimit($group);

        if ($this->blocksQuotas($group) && $taken + $seats > $capacity) {
            throw ValidationException::withMessages([
                'max_seats' => 'HC-07: el grupo ya tiene '.$taken.' de '.$capacity.' lugares repartidos o apartados; caben '.max(0, $capacity - $taken).'.',
            ]);
        }
    }

    /**
     * Los cupos se editan con la misma regla que las sesiones (LoadEditability, con el borrador incluido, 1.62): grupo sin cancelar y carga en borrador, propuesta,
     * en asignación docente o en ajuste; sin carga tampoco (supuesto por confirmar).
     *
     * @throws ValidationException
     */
    public function ensureEditable(Group $group): void
    {
        $this->editability->ensure($group, 'cupos', 'quotas', draft: true);
    }

    /**
     * Toma la carga del grupo (FOR SHARE) antes de bloquear el grupo: el orden de las transiciones de carga.
     */
    public function lockLoad(Group $group): void
    {
        $this->editability->lockLoad($group);
    }

    /**
     * Corre la escritura de cupos; un deadlock de la base sale como error de validación y no como un 500.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     *
     * @throws ValidationException
     */
    public function guard(Closure $work): mixed
    {
        return $this->editability->guard($work, 'quotas');
    }

    /**
     * La carrera, para ganar un cupo nuevo, está sin borrar y se ofrece activa en el campus del grupo (HC-13; que la carrera
     * esté inactiva no cuenta, CV20: solo cierra el nuevo ingreso). Una carrera borrada rechaza siempre; la falta de
     * oferta solo con HC-13 en Bloquea (RC-01).
     *
     * @throws ValidationException
     */
    public function ensureOffered(Career $career, Group $group): void
    {
        $offered = CareerCampus::query()->where('career_id', $career->getKey())->where('campus_id', $group->campus_id)->where('is_active', true)->exists();

        if ($career->trashed() || (! $offered && $this->blocksOffering($group))) {
            throw ValidationException::withMessages(["quotas.{$career->getKey()}" => 'La carrera no se ofrece en el campus del grupo.']);
        }
    }

    /**
     * Al aceptar un acuerdo: lo repartido, lo que apartan las demás propuestas (`$held`) y los lugares del acuerdo caben
     * en la capacidad. Es una red de seguridad: como la propuesta ya apartaba sus lugares, siempre debería caber. Si no
     * cabe, el mensaje dice cuántos lugares hay que liberar y cómo: rechazar o retirar otras propuestas (o bajar cupos)
     * si las hay, o bajar cupos si no.
     *
     * @throws ValidationException
     */
    public function ensureAgreementFits(Group $group, int $current, int $seats, int $held = 0): void
    {
        if (! $this->blocksQuotas($group)) {
            return;
        }

        $capacity = $this->capacityLimit($group);
        $taken = $current + $held;
        $missing = $taken + $seats - $capacity;

        if ($missing <= 0) {
            return;
        }

        $places = $missing === 1 ? '1 lugar' : "{$missing} lugares";

        throw ValidationException::withMessages(['max_seats' => $held > 0
            ? "HC-07: el grupo ya tiene {$taken} de {$capacity} lugares repartidos o apartados; caben ".max(0, $capacity - $taken).". Rechaza o retira {$places} de otras propuestas (o baja cupos) para poder aceptarlo."
            : "HC-07: el grupo ya tiene {$taken} de {$capacity} lugares repartidos; caben ".max(0, $capacity - $taken).". Baja {$places} de los cupos para poder aceptarlo.",
        ]);
    }

    /**
     * El error de HC-07 al repartir. Si hay lugares apartados por propuestas (`$held`), los dice y cuántos hay que quitar.
     */
    public function overCapacity(int $total, int $capacity, string $key = 'quotas', int $held = 0): ValidationException
    {
        if ($held === 0) {
            return ValidationException::withMessages([$key => "HC-07: los cupos suman {$total} y el grupo es de {$capacity} lugares."]);
        }

        $over = $total + $held - $capacity;

        return ValidationException::withMessages([
            $key => "HC-07: los cupos suman {$total} y las propuestas apartan {$held}; el grupo es de {$capacity} lugares. Quita {$over} ".($over === 1 ? 'lugar' : 'lugares').'.',
        ]);
    }

    /**
     * Si la excepción es el rechazo de HC-07 del trigger de la base (otra escritura cambió los cupos entre la
     * lectura y la escritura), la ValidationException con el mismo mensaje que la Action; si no, null.
     */
    public function fromDatabase(QueryException $e, string $key = 'quotas'): ?ValidationException
    {
        if (preg_match('/HC-07: los cupos del grupo suman (\d+) y su capacidad es (\d+)/', $e->getMessage(), $m) !== 1) {
            return null;
        }

        return $this->overCapacity((int) $m[1], (int) $m[2], $key);
    }

    /**
     * La violación del único de `group_quotas` (la carrera ya tiene cupo en el grupo): su ValidationException, o null.
     */
    public function fromUnique(QueryException $e): ?ValidationException
    {
        return str_contains($e->getMessage(), 'group_quotas_group_id_career_id_unique')
            ? ValidationException::withMessages(['career_id' => 'La carrera ya tiene cupo en este grupo.'])
            : null;
    }
}
