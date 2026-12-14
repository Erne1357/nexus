<?php

namespace App\Modules\Scheduling\Rules\Constraints;

/**
 * Marca la regla que, aunque se apague, sigue corriendo para vigilar un límite que un lineamiento no deja relajar
 * (HC-04 y el límite exterior del art. 157, C13).
 */
interface KeepsOuterLimit {}
