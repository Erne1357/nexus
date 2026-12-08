<?php

use Symfony\Component\Finder\Finder;

/*
| Lenguaje de la carga (tarea 1.121; DESIGN.md, «Lenguaje de la carga»). En las vistas de las pantallas de la carga
| (AcademicLoad, Scheduling y Staffing):
| - el faltante («Sin docente», «Sin salón», «Sin horario») es `x-core::missing-chip` (LV-03), no una ficha punteada
|   `warning` armada a mano;
| - los estados van con `x-core::status-badge`, no con `badge badge-<tono>` crudo;
| - el enlace a la ficha del docente lo decide `x-core::teacher-link` con su permiso (LV-02), nunca un
|   `route('faculty.teachers.show')` escrito en la vista.
| Las listas de abajo son lo que aún no migra (tareas 1.121.2 en adelante): cada PR de migración las achica, y una
| entrada que ya cumple hace fallar la prueba para que se quite.
*/

const LOAD_LANGUAGE_MODULES = ['AcademicLoad', 'Scheduling', 'Staffing'];

/** Vistas que aún arman a mano la ficha punteada `warning` de lo que falta. */
const LOAD_LANGUAGE_HANDMADE_MISSING = [
    'app/Modules/Staffing/Livewire/components/current-load-drawer/current-load-drawer.blade.php',
    'app/Modules/Staffing/Livewire/pages/validation-career/validation-career.blade.php',
    'app/Modules/Staffing/Livewire/pages/validation-department/validation-department.blade.php',
];

/** Vistas que aún pintan insignias con `badge badge-<tono>` crudo. */
const LOAD_LANGUAGE_RAW_BADGES = [
    'app/Modules/AcademicLoad/Livewire/pages/proposal/proposal.blade.php',
    'app/Modules/Staffing/Livewire/components/teacher-search/teacher-search.blade.php',
    'app/Modules/Staffing/Views/assign/teacher-tags.blade.php',
    'app/Modules/Staffing/Livewire/pages/validation-career/validation-career.blade.php',
    'app/Modules/Staffing/Views/offer/position.blade.php',
    'app/Modules/Staffing/Views/offer/selection/order.blade.php',
    'app/Modules/Staffing/Views/offer/selection/rooms.blade.php',
];

/**
 * Las vistas Blade de las pantallas de la carga que cumplen `$pattern`, por ruta desde la raíz, sin comentarios de Blade.
 *
 * @return list<string>
 */
function loadLanguageViewsMatching(string $pattern): array
{
    $root = dirname(__DIR__, 2);
    $matches = [];
    $folders = array_map(fn (string $module): string => "{$root}/app/Modules/{$module}", LOAD_LANGUAGE_MODULES);

    foreach (Finder::create()->files()->in($folders)->name('*.blade.php') as $file) {
        $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());

        if (preg_match($pattern, $source) === 1) {
            $matches[] = 'app/Modules/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen("{$root}/app/Modules/")));
        }
    }

    sort($matches);

    return $matches;
}

it('load screens build the missing chip with x-core::missing-chip (LV-03), except the allowlist', function () {
    $offenders = loadLanguageViewsMatching('/["\'][^"\'\n]*(\bborder-dashed\b[^"\'\n]*\bborder-warning\b|\bborder-warning\b[^"\'\n]*\bborder-dashed\b)/');

    expect(array_values(array_diff($offenders, LOAD_LANGUAGE_HANDMADE_MISSING)))->toBe([])
        ->and(array_values(array_diff(LOAD_LANGUAGE_HANDMADE_MISSING, $offenders)))->toBe([]);
});

it('load screens paint states with x-core::status-badge, not raw badge-<tone> classes, except the allowlist', function () {
    $offenders = loadLanguageViewsMatching('/(?<![\w-])badge(?![\w-])[^\n]*\bbadge-(success|warning|error|info)\b/');

    expect(array_values(array_diff($offenders, LOAD_LANGUAGE_RAW_BADGES)))->toBe([])
        ->and(array_values(array_diff(LOAD_LANGUAGE_RAW_BADGES, $offenders)))->toBe([]);
});

it('load screens never link to the teacher page by hand: x-core::teacher-link decides with the permission (LV-02)', function () {
    expect(loadLanguageViewsMatching('/route\(\s*[\'"]faculty\.teachers\.show[\'"]/'))->toBe([]);
});
