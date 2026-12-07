<?php

namespace App\Modules\Core\DataPackages;

/**
 * Un tipo de operación de los paquetes de datos (`php artisan data:apply`, ADR-0041; guía en
 * docs/operacion/datos-produccion.md). Cada módulo declara los suyos en `dataOperations()` de su provider y Core los junta
 * en DataOperationRegistry, así Core no conoce a los módulos de la derecha del mapa.
 *
 * Una operación expresa un **estado deseado** («que el grupo tenga a este docente»), no una orden: si ya se cumple,
 * apply() responde «sin cambios» y repetir el paquete es seguro. Las claves del archivo son de negocio (RFC, clave de
 * materia, código de periodo), nunca UUID. Toda escritura pasa por las Actions del módulo, que aplican sus reglas: si una
 * regla bloquea, el paquete falla con su mensaje.
 *
 * Se resuelve con el contenedor, así que puede recibir Actions en el constructor. No guarda estado entre operaciones:
 * prepare() devuelve una PreparedOperation nueva con lo resuelto.
 */
interface DataOperation
{
    /**
     * El nombre en el archivo, con la forma `modulo.recurso` (`staffing.group_teacher`).
     */
    public static function type(): string;

    /**
     * Qué hace, en español, para `php artisan data:operations` y la guía.
     */
    public static function summary(): string;

    /**
     * Las reglas de validación de Laravel de los campos de la operación, sin `tipo`.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * Resuelve las claves de negocio de los campos ya validados a registros, sin escribir nada.
     *
     * @param  array<string, mixed>  $fields
     *
     * @throws InvalidDataPackage si una clave no existe o es ambigua
     */
    public function prepare(array $fields): PreparedOperation;
}
