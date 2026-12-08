<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Authorization\Actor;

/**
 * A dónde va quien entra al Inicio cuando su pantalla de llegada no es el mapa (SEL-22): un módulo a la derecha de
 * Scheduling, que es el dueño del mapa (la ruta `home`), puede decir «a este perfil, ahora, le toca otra pantalla»
 * sin que Scheduling lo importe. Staffing lo implementa para el docente en su orden de selección.
 *
 * Sin estado entre peticiones (Octane): se pregunta con el Actor de la petición en curso.
 */
interface HomeDestination
{
    /** El parámetro que pide el mapa aunque el Inicio lleve a otra pantalla (`/?mapa=1`). */
    public const string MAP_QUERY = 'mapa';

    /**
     * La dirección a la que lleva el Inicio a este perfil, o null si el Inicio es el mapa de siempre.
     */
    public function urlFor(Actor $context): ?string;
}
