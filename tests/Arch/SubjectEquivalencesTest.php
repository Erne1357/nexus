<?php

use App\Modules\Academic\Models\SubjectEquivalence;

/*
| EXP-01 a EXP-04 (tarea 1.118): fuera de Academic, las equivalencias de materias se leen solo con
| EquivalentSubjectsQuery, que aplica el veto y la no transitividad; nadie lee el modelo ni la tabla directo.
*/

foreach (['Faculty', 'Scheduling', 'Staffing', 'Solver', 'AcademicLoad'] as $module) {
    arch("{$module} reads subject equivalences only through EquivalentSubjectsQuery")
        ->expect("App\\Modules\\{$module}")
        ->not->toUse(SubjectEquivalence::class);
}

test('no module outside Academic names the subject_equivalences table', function () {
    $root = dirname(__DIR__, 2);
    $violations = [];

    foreach (glob("{$root}/app/Modules/*", GLOB_ONLYDIR) as $module) {
        if (basename($module) === 'Academic') {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_contains((string) file_get_contents($file->getPathname()), 'subject_equivalences')) {
                $violations[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }

    expect($violations)->toBe([]);
});
