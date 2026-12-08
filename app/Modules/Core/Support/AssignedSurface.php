<?php

namespace App\Modules\Core\Support;

/**
 * La superficie «asignado» de la carga (LV-01; DESIGN.md, «Lenguaje de la carga»): todo grupo que ya tiene docente (por
 * elección previa, por la orden de selección o asignado a mano) va con el relleno lila y el riel de 4 px a la izquierda,
 * en toda pantalla de la carga. Son utilidades de Tailwind sobre los tokens `assigned` de resources/css/app.css, que
 * cambian solas con el tema oscuro. El riel es una sombra interior: no mueve el contenido, pero quien la usa deja 4 px
 * más de margen a la izquierda (`pl-5` en lugar de `pl-4`).
 *
 * ```blade
 * <li @class(['px-4 py-3', \App\Modules\Core\Support\AssignedSurface::classes() => $row->hasTeacher()])>
 * ```
 */
final class AssignedSurface
{
    /** Solo el relleno lila (una fila de tabla, cuyo riel va en su primera celda). */
    public const string FILL = 'bg-assigned';

    /** Solo el riel de 4 px (la primera celda de una fila de tabla: el riel en `tr` no se pinta con las celdas). */
    public const string RAIL = 'shadow-[inset_4px_0_0_var(--color-assigned-border)]';

    /** El relleno lila y el riel de 4 px. */
    public const string SURFACE = self::FILL.' '.self::RAIL;

    /** El borde de una ficha asignada que ya tiene filete propio (tarjetas, bloques de la semana). */
    public const string BORDER = 'border-assigned-border/45';

    /** La clave del grupo sobre la superficie asignada. */
    public const string KEY = 'text-assigned-content';

    /**
     * Las clases de la superficie, o nada si el grupo no tiene docente.
     */
    public static function classes(bool $assigned = true): string
    {
        return $assigned ? self::SURFACE : '';
    }
}
