<?php

namespace App\Modules\Core\Enums;

/** Restricción dura (HC) o preferencia blanda (SC). */
enum ConflictRuleKind: string
{
    case Hard = 'hard';
    case Soft = 'soft';
}
