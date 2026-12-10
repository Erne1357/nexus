<?php

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\DataOperationRegistry;
use App\Modules\Core\ModuleServiceProvider;
use Illuminate\Container\Container;
use Illuminate\Support\Str;

/*
| Los tipos de operación de los paquetes de datos (ADR-0042): cada módulo registra solo los suyos, desde su provider, y
| viven en `<Modulo>/DataOperations`; el catálogo completo se arma sin tipos repetidos ni mal nombrados. Core define el
| contrato y no conoce a los módulos de la derecha (eso lo revisa ModulesTest).
*/

/** @return array<string, list<class-string>> los tipos que declara cada módulo, por su carpeta */
function dataOperationsByModule(): array
{
    $root = dirname(__DIR__, 2);
    $byModule = [];

    foreach (glob("{$root}/app/Modules/*", GLOB_ONLYDIR) as $directory) {
        $module = basename($directory);
        $provider = "App\\Modules\\{$module}\\{$module}ServiceProvider";
        $byModule[$module] = (new $provider(new Container))->dataOperations();
    }

    return $byModule;
}

it('cada módulo registra solo tipos de su carpeta DataOperations, finales y con el contrato', function () {
    $violations = [];

    foreach (dataOperationsByModule() as $module => $classes) {
        foreach ($classes as $class) {
            if (! str_starts_with($class, "App\\Modules\\{$module}\\DataOperations\\")
                || ! is_subclass_of($class, DataOperation::class)
                || ! (new ReflectionClass($class))->isFinal()) {
                $violations[] = "{$module}: {$class}";
            }
        }
    }

    expect($violations)->toBe([]);
});

it('el tipo de cada operación empieza con el alias de su módulo', function () {
    $violations = [];

    foreach (dataOperationsByModule() as $module => $classes) {
        foreach ($classes as $class) {
            if (! str_starts_with($class::type(), str_replace('-', '_', Str::kebab($module)).'.')) {
                $violations[] = "{$class}: {$class::type()}";
            }
        }
    }

    expect($violations)->toBe([]);
});

it('el catálogo de todos los módulos se arma sin tipos repetidos', function () {
    $root = dirname(__DIR__, 2);
    $providers = array_map(fn (string $directory): ModuleServiceProvider => new ('App\\Modules\\'.basename($directory).'\\'.basename($directory).'ServiceProvider')(new Container), glob("{$root}/app/Modules/*", GLOB_ONLYDIR));

    expect(DataOperationRegistry::fromModules($providers)->all())->toHaveKeys([
        'core.access_invitation', 'facilities.room_block', 'faculty.external_load', 'faculty.teacher', 'scheduling.group_room', 'scheduling.group_teaching_department', 'staffing.selection_access_hold', 'staffing.selection_draft', 'staffing.prior_choice', 'staffing.group_teacher', 'staffing.recompute_term',
    ]);
});
