<?php

namespace App\Modules\Core\Links;

/**
 * Lo que un nombre de las pantallas de la carga puede enlazar (DESIGN.md, «Lenguaje de la carga»; LV-02). Core solo
 * conoce el tipo: a dónde lleva y quién lo puede abrir lo registra en EntityLinks el módulo dueño de la página destino.
 */
enum EntityType: string
{
    /** La ficha del docente (Faculty, TeacherPolicy `view`). */
    case Teacher = 'teacher';

    /** El salón en el mapa del campus (Scheduling, Inicio con `?lugar=`). */
    case Room = 'room';

    /** La materia en el catálogo de Materias, buscada por su clave (Academic). */
    case Subject = 'subject';
}
