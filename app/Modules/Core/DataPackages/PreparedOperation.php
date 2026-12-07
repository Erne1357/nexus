<?php

namespace App\Modules\Core\DataPackages;

use App\Modules\Core\Models\User;

/**
 * Una operación de un paquete con sus claves ya resueltas (DataOperation::prepare()), lista para aplicarse dentro de la
 * transacción del paquete.
 */
interface PreparedOperation
{
    /**
     * Lleva los datos al estado deseado con las Actions del módulo, a nombre de `$actor`, o dice que ya estaban así. Una
     * regla del dominio que bloquea lanza su ValidationException y el paquete completo se revierte.
     */
    public function apply(User $actor): OperationOutcome;
}
