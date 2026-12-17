<?php

namespace App\Modules\Core\Authorization;

/**
 * En qué etapa va la carga del puesto activo, para plegar «Carga del semestre» del menú por puesto (MN-10). Core no conoce
 * las cargas, que están a su derecha en el mapa de módulos: liga NoCurrentLoadMoment y AcademicLoad lo reemplaza en su
 * register().
 */
interface CurrentLoadMoment
{
    /**
     * El momento de la carga, o null si el puesto activo no es jefe de departamento ni JPD (MN-06), no hay periodo de carga
     * o no tiene cargas en su alcance.
     */
    public function of(Actor $context): ?LoadMoment;

    /**
     * Olvida lo que recordó en esta petición: un cambio de estado de una carga a mitad de la petición (o de una prueba)
     * tiene que verse en la siguiente lectura. AcademicLoadVisibility::forget() lo llama.
     */
    public function forget(): void;
}
