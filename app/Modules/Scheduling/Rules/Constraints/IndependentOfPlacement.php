<?php

namespace App\Modules\Scheduling\Rules\Constraints;

/**
 * Marca las reglas que no dependen de dónde quedan las sesiones (HC-07, HC-08, HC-13, HC-24): el motor las recibe como
 * entrada. Las listas de ids salen de aquí (ScheduleValidator::inputRules()), no de un arreglo literal.
 */
interface IndependentOfPlacement {}
