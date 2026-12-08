<?php

use Symfony\Component\Finder\Finder;

/*
| CO-15: el límite de un nombramiento (`role_assignments.permission_limit`) solo resta, pero quien lo escribe decide qué
| ve una persona. Solo lo escriben AppointRole y SetAssignmentPermissions (el modelo declara su cast).
*/

it('CO-15: solo AppointRole y SetAssignmentPermissions escriben permission_limit', function () {
    $root = dirname(__DIR__, 2);
    $allowed = [
        'app/Modules/Core/Actions/AppointRole.php',
        'app/Modules/Core/Actions/SetAssignmentPermissions.php',
        'app/Modules/Core/Models/RoleAssignment.php',
    ];
    $writers = [];

    foreach (Finder::create()->files()->name('*.php')->in("{$root}/app") as $file) {
        $path = substr($file->getPathname(), strlen($root) + 1);

        if (! in_array($path, $allowed, true) && preg_match("/'permission_limit'\\s*=>/", $file->getContents()) === 1) {
            $writers[] = $path;
        }
    }

    expect($writers)->toBe([]);
});
