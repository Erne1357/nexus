<?php

namespace App\Modules\Scheduling\Rules\Constraints;

/**
 * Marca las reglas que se leen como total del grupo (HC-12): una celda sola no las cumple ni las rompe. Las listas de
 * ids salen de aquí (ScheduleValidator::totalRules()), no de un arreglo literal.
 */
interface GroupTotalRule {}
