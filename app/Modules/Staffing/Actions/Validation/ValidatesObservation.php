<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Scheduling\Rules\QuotaRules;
use App\Modules\Staffing\Enums\LoadObservationKind;
use Illuminate\Validation\ValidationException;

/**
 * VC-02: las reglas de forma que comparten registrar y editar una observación (tipo, cantidad y nota).
 */
trait ValidatesObservation
{
    /**
     * @return array{0: ?int, 1: ?string} la cantidad y la nota ya limpias
     *
     * @throws ValidationException
     */
    private function cleanKindFields(LoadObservationKind $kind, ?int $quantity, ?string $note): array
    {
        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : $note;

        if ($note !== null && mb_strlen($note) > 500) {
            throw ValidationException::withMessages(['note' => 'La nota no puede pasar de 500 caracteres.']);
        }

        if ($kind === LoadObservationKind::Other && $note === null) {
            throw ValidationException::withMessages(['note' => 'Escriba la nota de la observación.']);
        }

        if ($kind->needsQuantity() && ($quantity === null || $quantity < 1)) {
            throw ValidationException::withMessages(['quantity' => 'Indique la cantidad, mayor que cero.']);
        }

        if ($kind->needsQuantity() && $quantity > QuotaRules::MAX_SEATS) {
            throw ValidationException::withMessages(['quantity' => 'La cantidad no puede pasar de '.QuotaRules::MAX_SEATS.'.']);
        }

        return [$kind->needsQuantity() ? $quantity : null, $note];
    }
}
