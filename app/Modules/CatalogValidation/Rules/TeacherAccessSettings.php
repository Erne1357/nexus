<?php

namespace App\Modules\CatalogValidation\Rules;

use App\Modules\Core\Rules\MailDispatches;

/**
 * Si validar el catálogo de docentes da acceso a los docentes (AC-09, tarea 1.96). Desde 1.160 lo decide el envío
 * `catalog_validation.teacher_invitation` de «Correos y colas › Envíos» (CE-03, D3 del 11 de diciembre de 2026), que
 * reemplazó al parámetro `catalog_validation.invite_on_validation` y nace apagado como él. Apagado, ni la validación ni
 * sus invitaciones automáticas (correo capturado, adscripción, usuario nuevo) mandan invitaciones, el jefe tampoco
 * puede mandarlas desde la ficha (AC-07; supuesto por confirmar, el parámetro ya lo decidía así) y solo el admin da
 * acceso (CF-07). Lo cambia quien administra la cuenta de correo (`core.mail.connect`), sin despliegue.
 */
final class TeacherAccessSettings
{
    /** El envío de la invitación al validar el catálogo de docentes (CE-03). */
    public const string DISPATCH = 'catalog_validation.teacher_invitation';

    public static function invitesOnValidation(): bool
    {
        return MailDispatches::enabled(self::DISPATCH);
    }
}
