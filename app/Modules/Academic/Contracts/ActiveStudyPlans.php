<?php

namespace App\Modules\Academic\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * Las retículas activas, para la lista de Materias del jefe de departamento (SEL-19): planes de estudio con al menos un
 * alumno activo. Academic no conoce a los alumnos, que están a su derecha en el mapa de módulos: liga
 * AllStudyPlansActive (sin Students todas las retículas cuentan, como si el filtro no existiera) y Students lo
 * reemplaza en su register().
 */
interface ActiveStudyPlans
{
    /**
     * @return list<string>|null ids de los planes activos; null si no se puede decidir y no se restringe nada
     */
    public function ids(): ?array;

    /**
     * @return array<string, int>|null alumnos con estatus `activo` por id de plan (solo los que tienen); null sin el módulo de alumnos
     */
    public function counts(): ?array;

    /**
     * Los ids de los planes con alumnos activos como subconsulta, para filtrar en SQL sin traerlos (CV20): la misma
     * lectura de ids().
     *
     * @return Builder|null null sin el módulo de alumnos
     */
    public function planIdsQuery(): ?Builder;
}
