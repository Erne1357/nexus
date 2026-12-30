<?php

use App\Modules\Core\Http\Controllers\HealthEndpoint;
use App\Modules\Core\Http\Middleware\TagModule;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Observability\CanonicalLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;

/*
| La observabilidad cubre toda la app (ADR-0041): un módulo, una ruta o un trabajo de cola nuevos que quedaran sin su
| módulo saldrían como `core` en los tableros, sin que nada fallara. Estas pruebas fallan en ese caso.
*/

/** El módulo con el que TagModule etiqueta la ruta, o null si no la etiqueta. */
function routeModuleTag(RoutingRoute $route): ?string
{
    $tags = array_values(array_filter(
        $route->gatherMiddleware(),
        fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, TagModule::class.':'),
    ));

    expect(count($tags))->toBeLessThanOrEqual(1, "{$route->uri()} lleva dos módulos");

    return $tags === [] ? null : substr($tags[0], strlen(TagModule::class) + 1);
}

/** El módulo dueño de la ruta según su componente Livewire o su controlador; null si es de un paquete o una closure. */
function routeModuleOwner(RoutingRoute $route): ?string
{
    // Una URL vieja (ADR-0045) comparte controlador de Core: es del módulo de la ruta a la que lleva.
    if (is_string($legacyTo = $route->getAction('legacy_to'))) {
        return routeModuleOwner(Route::getRoutes()->getByName($legacyTo));
    }

    $component = $route->getAction('livewire_component');

    if (is_string($component)) {
        return str_contains($component, '::') ? strstr($component, '::', true) : "{$component} (sin módulo)";
    }

    $controller = $route->getControllerClass();

    return $controller !== null && str_starts_with($controller, 'App\\') ? CanonicalLog::moduleOf($controller) : null;
}

/** @return list<string> los alias de los módulos registrados */
function registeredModuleAliases(): array
{
    return array_values(array_map(
        fn (ModuleServiceProvider $provider): string => CanonicalLog::moduleOf($provider::class),
        app()->getProviders(ModuleServiceProvider::class),
    ));
}

it('registra el provider de toda carpeta de app/Modules, que es quien etiqueta sus rutas', function () {
    $folders = array_map(
        fn (string $folder): string => CanonicalLog::moduleOf('App\\Modules\\'.basename($folder).'\\X'),
        glob(app_path('Modules/*'), GLOB_ONLYDIR),
    );

    expect(registeredModuleAliases())->toEqualCanonicalizing($folders);
});

it('etiqueta cada ruta con el módulo dueño de su pantalla o controlador', function () {
    $wrong = [];

    foreach (Route::getRoutes() as $route) {
        $owner = routeModuleOwner($route);

        // `/health` no escribe línea: ObserveRequest la salta.
        if ($owner === null || $route->getControllerClass() === HealthEndpoint::class) {
            continue;
        }

        if (($tag = routeModuleTag($route)) !== $owner) {
            $wrong[] = "{$route->uri()}: es de {$owner} y sale como ".($tag ?? 'core (sin etiqueta)');
        }
    }

    expect($wrong)->toBe([]);
});

it('deja sin etiqueta solo rutas de paquetes, que salen como core', function () {
    $untagged = [];

    foreach (Route::getRoutes() as $route) {
        $controller = (string) $route->getControllerClass();
        $package = str_starts_with($controller, 'Laravel\\Fortify\\')          // login de Core (ADR-0004)
            || $controller === HealthEndpoint::class
            || preg_match('#^(livewire-[0-9a-f]+/|mary/|storage/|_boost/|up$)#', $route->uri()) === 1;

        if (! $package && routeModuleTag($route) === null) {
            $untagged[] = implode('|', $route->methods()).' '.$route->uri();
        }
    }

    expect($untagged)->toBe([]);
});

it('escribe request.done con el módulo de la ruta en todos los módulos que tienen rutas', function () {
    $calls = new ArrayObject;
    Log::spy()->shouldReceive('log')->andReturnUsing(function (string $level, string $message, array $context = []) use ($calls): void {
        if ($message === 'request.done') {
            $calls[] = $context['module'];
        }
    });

    $first = [];
    foreach (Route::getRoutes() as $route) {
        $tag = routeModuleTag($route);

        if ($tag !== null && in_array('GET', $route->methods(), true) && $route->parameterNames() === []) {
            $first[$tag] ??= $route->uri();
        }
    }

    $withRoutes = array_map(
        fn (string $file): string => CanonicalLog::moduleOf('App\\Modules\\'.basename(dirname($file, 2)).'\\X'),
        glob(app_path('Modules/*/Routes/web.php')),
    );
    expect(array_keys($first))->toEqualCanonicalizing($withRoutes);

    foreach ($first as $uri) {
        $this->get('/'.ltrim($uri, '/'));
    }

    expect($calls->getArrayCopy())->toBe(array_keys($first));
});

it('saca de un módulo registrado todo trabajo, listener y notificación en cola', function () {
    $modules = registeredModuleAliases();
    $queued = 0;
    $wrong = [];

    // Solo archivos de clase: las migraciones y los componentes Livewire empiezan con número o minúscula.
    foreach (Finder::create()->files()->in(app_path())->name('/^[A-Z]\w*\.php$/') as $file) {
        $class = 'App\\'.str_replace('/', '\\', substr($file->getRelativePathname(), 0, -4));

        if (! class_exists($class) || ! is_subclass_of($class, ShouldQueue::class)) {
            continue;
        }

        $queued++;

        // `displayName()` cambiaría el nombre con el que LogJobOutcome saca el módulo.
        if (! str_starts_with($class, 'App\\Modules\\') || ! in_array(CanonicalLog::moduleOf($class), $modules, true) || method_exists($class, 'displayName')) {
            $wrong[] = $class;
        }
    }

    expect($wrong)->toBe([])
        ->and($queued)->toBeGreaterThan(40);
});
