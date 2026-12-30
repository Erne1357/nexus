<?php

use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\NavigationArea;
use App\Modules\Core\Enums\NavigationGroup;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\MenuEntry;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Navigation\RecentPages;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Students\Models\Student;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/*
| Navegación por rol. Cada módulo declara sus entradas en navigation() de su provider y Core las
| junta en un registro inmutable al arrancar; el menú las agrupa por área y, dentro de un área, por grupo
| (ADR-0015, MN-01). Inicio no es una entrada: el menú lo pinta aparte, para cualquier usuario activo.
| Una entrada puede depender del periodo activo (MN-02): quien no la puede ver sin estar disponible no la
| ve, y el admin la ve con su motivo. DemoCatalog (tests/Fixtures/Modules) declara "Saludo", para
| coordinadores (por Actor), en Servicios escolares, y "Elementos", por la ability viewAny de su policy
| (solo admin), en Recursos humanos.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C2']);
});

function withDemoCatalogNavigation(): void
{
    // Al arrancar, Laravel indexa los nombres de las rutas y Core arma el registro; un módulo
    // registrado después obliga a hacer todo otra vez.
    registerDemoCatalog();
}

/**
 * Un registro armado a mano, para probar el agrupado sin depender de lo que declaren los módulos:
 * "Cargas" (Administración) la ve cualquiera y va primero; "Propuestas" (Académico) solo el coordinador (y
 * el admin); "Avisos" (Académico) cualquiera; "Plantilla" (Recursos humanos) quien pase viewAny de Campus.
 */
function handBuiltNavigation(): Navigation
{
    return new Navigation([
        new NavigationItem('Cargas', 'home', 'o-table-cells', NavigationArea::Administracion),
        new NavigationItem('Propuestas', 'home', 'o-document-text', NavigationArea::Academico,
            visible: static fn (Actor $context): bool => $context->allowsAny(AcademicLoadPermission::ProposalCreate)),
        new NavigationItem('Avisos', 'home', 'o-bell', NavigationArea::Academico),
        new NavigationItem('Plantilla', 'core.campuses', 'o-users', NavigationArea::RecursosHumanos,
            ability: 'viewAny', arguments: [Campus::class]),
    ]);
}

/**
 * Las etiquetas visibles por área, con el valor del área como llave y en el orden del menú.
 *
 * @return array<string, list<string>>
 */
function navigationAreasFor(?User $user, ?Navigation $navigation = null): array
{
    if ($user !== null) {
        test()->actingAs($user);
    }

    $areas = [];

    foreach (($navigation ?? app(Navigation::class))->visibleByArea(app(Actor::class)) as $area) {
        foreach ($area['groups'] as $group) {
            foreach ($group['entries'] as $entry) {
                $areas[$area['area']->value][] = $entry->item->label;
            }
        }
    }

    return $areas;
}

/**
 * Las etiquetas visibles por grupo de un área («—» para las que no van en grupo), en el orden del menú.
 *
 * @return array<string, list<string>>
 */
function navigationGroupsFor(User $user, NavigationArea $area, ?Navigation $navigation = null): array
{
    test()->actingAs($user);

    $found = collect(($navigation ?? app(Navigation::class))->visibleByArea(app(Actor::class)))
        ->firstWhere('area', $area);

    $groups = [];

    foreach ($found['groups'] ?? [] as $group) {
        $groups[$group['group']?->value ?? '—'] = array_map(fn (MenuEntry $entry): string => $entry->item->label, $group['entries']);
    }

    return $groups;
}

/**
 * @return list<string>
 */
function navigationLabelsFor(?User $user): array
{
    if ($user !== null) {
        test()->actingAs($user);
    }

    return array_map(
        fn (NavigationItem $item): string => $item->label,
        app(Navigation::class)->visibleTo(app(Actor::class)),
    );
}

/**
 * Una entrada de prueba: va a Inicio para no depender de rutas de módulos. Sin área, la de su grupo o, sin grupo, Carga
 * académica, el área con más grupos (tarea 1.24.6).
 */
function testEntry(string $label, ?NavigationArea $area = null, ?NavigationGroup $group = null, int $order = 0, ?Closure $whyUnavailable = null): NavigationItem
{
    return new NavigationItem($label, 'home', 'o-home', $area ?? $group?->area() ?? NavigationArea::CargaAcademica, group: $group, order: $order, whyUnavailable: $whyUnavailable);
}

it('Inicio no es una entrada del registro: el menú lo pinta aparte', function () {
    expect(collect(app(Navigation::class)->items())->pluck('route'))->not->toContain('home')
        ->and(app(Navigation::class)->forRoute('home'))->toBeNull();
});

it('toda entrada declara su área como cuarto argumento', function () {
    expect(fn () => new NavigationItem('Inicio', 'home', 'o-home'))->toThrow(ArgumentCountError::class)
        ->and(fn () => new NavigationItem('Inicio', 'home', 'o-home', 'academico'))->toThrow(TypeError::class)
        ->and(new NavigationItem('Inicio', 'home', 'o-home', NavigationArea::Administracion))->area->toBe(NavigationArea::Administracion);
});

it('MN-01: una entrada no puede ir en un grupo de otra área', function () {
    expect(fn () => testEntry('Campus', NavigationArea::Academico, NavigationGroup::Institucion))
        ->toThrow(InvalidArgumentException::class, 'El grupo Institución es del área Administración')
        ->and(testEntry('Campus', NavigationArea::Administracion, NavigationGroup::Institucion))->group->toBe(NavigationGroup::Institucion);
});

describe('agrupado por área', function () {
    it('pone las áreas en el orden del enum y, dentro de cada una, las entradas en el orden en que se declaran', function () {
        $admin = User::factory()->admin()->create();

        expect(navigationAreasFor($admin, handBuiltNavigation()))->toBe([
            'academico' => ['Propuestas', 'Avisos'],
            'recursos_humanos' => ['Plantilla'],
            'administracion' => ['Cargas'],
        ]);
    });

    it('deja fuera las entradas que el rol no ve y las áreas que se quedan vacías', function () {
        $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create();
        $docente = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

        // Plantilla, la única de Recursos humanos, pide la ability viewAny de Campus: ninguno de los dos la pasa.
        expect(navigationAreasFor($coordinador, handBuiltNavigation()))->toBe([
            'academico' => ['Propuestas', 'Avisos'],
            'administracion' => ['Cargas'],
        ])
            ->and(navigationAreasFor($docente, handBuiltNavigation()))->toBe([
                'academico' => ['Avisos'],
                'administracion' => ['Cargas'],
            ]);
    });

    it('no arma ningún grupo sin sesión ni para un usuario inactivo', function () {
        expect(navigationAreasFor(null, handBuiltNavigation()))->toBe([])
            ->and(navigationAreasFor(User::factory()->admin()->create(['is_active' => false]), handBuiltNavigation()))->toBe([]);
    });

    it('agrupa las entradas que declaran los módulos', function () {
        withDemoCatalogNavigation();

        $admin = User::factory()->admin()->create();
        $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create();

        // Presencia y ausencia, no listas exactas, como arriba.
        expect(navigationAreasFor($admin))
            ->academico->toContain('Validación de catálogos')
            ->carga_academica->toContain('Propuesta de carrera', 'Editor de horarios')
            ->servicios_escolares->toContain('Saludo')
            ->recursos_humanos->toContain('Elementos')
            ->administracion->toContain('Campus', 'Periodos', 'Importaciones')
            ->and(navigationAreasFor($coordinador))
            ->carga_academica->toContain('Horarios publicados')
            ->servicios_escolares->toContain('Saludo')
            ->not->toHaveKey('administracion');
    });
});

describe('MN-01: grupos dentro de un área', function () {
    it('pone primero las entradas sin grupo y luego los grupos en el orden del enum', function () {
        $navigation = new Navigation([
            testEntry('Cierre', group: NavigationGroup::CierrePublicacion),
            testEntry('Suelta'),
            testEntry('Horarios', group: NavigationGroup::Horarios),
            testEntry('Propuesta', group: NavigationGroup::Propuesta),
        ]);

        expect(navigationGroupsFor(User::factory()->admin()->create(), NavigationArea::CargaAcademica, $navigation))->toBe([
            '—' => ['Suelta'],
            'propuesta' => ['Propuesta'],
            'horarios' => ['Horarios'],
            'cierre_publicacion' => ['Cierre'],
        ]);
    });

    it('dentro de un grupo ordena por `order` y, a igual orden, por el registro', function () {
        $navigation = new Navigation([
            testEntry('Publicados', group: NavigationGroup::CierrePublicacion, order: 1),
            testEntry('Cierre', group: NavigationGroup::CierrePublicacion),
            testEntry('Avance', group: NavigationGroup::CierrePublicacion),
        ]);

        expect(navigationGroupsFor(User::factory()->admin()->create(), NavigationArea::CargaAcademica, $navigation))
            ->toBe(['cierre_publicacion' => ['Cierre', 'Avance', 'Publicados']]);
    });

    it('no muestra un grupo sin entradas visibles para el rol', function () {
        $navigation = new Navigation([
            testEntry('Horarios', group: NavigationGroup::Horarios),
            new NavigationItem('Propuestas', 'home', 'o-home', NavigationArea::CargaAcademica, group: NavigationGroup::Propuesta,
                visible: static fn (): bool => false),
        ]);

        expect(navigationGroupsFor(User::factory()->admin()->create(), NavigationArea::CargaAcademica, $navigation))
            ->toBe(['horarios' => ['Horarios']]);
    });

    it('lleva encabezados solo si el área muestra dos grupos o más y ocho entradas o más', function (array $sizes, bool $headings) {
        $items = [];
        $groups = [NavigationGroup::Propuesta, NavigationGroup::Horarios, NavigationGroup::Asignacion];

        foreach ($sizes as $index => $size) {
            foreach (range(1, $size) as $number) {
                $items[] = testEntry("E{$index}-{$number}", group: $groups[$index]);
            }
        }

        $this->actingAs(User::factory()->admin()->create());
        $area = (new Navigation($items))->visibleByArea(app(Actor::class))[0];

        expect($area['headings'])->toBe($headings);
    })->with([
        'dos grupos y ocho entradas' => [[5, 3], true],
        'tres grupos y nueve entradas' => [[3, 3, 3], true],
        'dos grupos y siete entradas: lista plana' => [[4, 3], false],
        'un grupo con diez entradas: lista plana' => [[10], false],
    ]);

    it('las entradas sin grupo no cuentan como grupo para los encabezados', function () {
        $items = [testEntry('Suelta'), ...array_map(fn (int $number): NavigationItem => testEntry("P{$number}", group: NavigationGroup::Propuesta), range(1, 8))];

        $this->actingAs(User::factory()->admin()->create());

        expect((new Navigation($items))->visibleByArea(app(Actor::class))[0]['headings'])->toBeFalse();
    });
});

describe('MN-02: disponibilidad en el periodo activo', function () {
    beforeEach(function () {
        $this->navigation = new Navigation([
            testEntry('Siempre'),
            testEntry('Sin validación', group: NavigationGroup::Horarios, whyUnavailable: static fn (): string => 'No hay validación abierta'),
            testEntry('Disponible', group: NavigationGroup::Propuesta, whyUnavailable: static fn (): ?string => null),
        ]);
    });

    it('quien no es admin no ve lo que no está disponible en el periodo', function () {
        $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create();

        expect(navigationAreasFor($coordinador, $this->navigation))->toBe(['carga_academica' => ['Siempre', 'Disponible']]);
    });

    it('el admin lo ve, marcado con su motivo; lo disponible va sin motivo', function () {
        $this->actingAs(User::factory()->admin()->create());

        $entries = collect($this->navigation->visibleByArea(app(Actor::class))[0]['groups'])
            ->flatMap(fn (array $group): array => $group['entries'])
            ->mapWithKeys(fn (MenuEntry $entry): array => [$entry->item->label => $entry->hiddenReason]);

        expect($entries->all())->toBe(['Siempre' => null, 'Disponible' => null, 'Sin validación' => 'No hay validación abierta']);
    });

    it('visibleTo da lo mismo que el menú, aplanado y en su orden', function () {
        $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create();
        $this->actingAs($coordinador);

        expect(array_map(fn (NavigationItem $item): string => $item->label, $this->navigation->visibleTo(app(Actor::class))))
            ->toBe(['Siempre', 'Disponible']);
    });

    it('evalúa cada condición una vez por menú, aunque la compartan varias entradas', function () {
        $calls = 0;
        $condition = function () use (&$calls): ?string {
            $calls++;

            return null;
        };

        $navigation = new Navigation([
            testEntry('A', group: NavigationGroup::Horarios, whyUnavailable: $condition),
            testEntry('B', group: NavigationGroup::Horarios, whyUnavailable: $condition),
            testEntry('C', group: NavigationGroup::Asignacion, whyUnavailable: $condition),
        ]);

        $this->actingAs(User::factory()->admin()->create());
        $navigation->visibleByArea(app(Actor::class));

        expect($calls)->toBe(1);
    });

    it('no evalúa la condición de una entrada que el rol no puede ver', function () {
        $navigation = new Navigation([
            new NavigationItem('Oculta', 'home', 'o-home', NavigationArea::Academico,
                visible: static fn (): bool => false,
                whyUnavailable: static fn (): never => throw new LogicException('No debió evaluarse')),
        ]);

        $this->actingAs(User::factory()->admin()->create());

        expect($navigation->visibleByArea(app(Actor::class)))->toBe([]);
    });
});

describe('entrada de una ruta', function () {
    it('da la entrada declarada para una ruta, la vea o no el usuario', function () {
        $item = app(Navigation::class)->forRoute('core.campuses');

        expect($item)
            ->label->toBe('Campus')
            ->area->toBe(NavigationArea::Administracion)
            ->group->toBe(NavigationGroup::Institucion)
            ->and(app(Navigation::class)->forRoute('imports.wizard'))
            ->label->toBe('Importaciones')
            ->area->toBe(NavigationArea::Administracion)
            ->group->toBe(NavigationGroup::Datos);
    });

    it('da la primera entrada si dos declaran la misma ruta', function () {
        expect(handBuiltNavigation()->forRoute('home')->label)->toBe('Cargas');
    });

    it('con el contexto, da la primera entrada de la ruta que el usuario ve, y si no ve ninguna, la primera', function () {
        $navigation = new Navigation([
            new NavigationItem('Validar', 'core.campuses', 'o-check', NavigationArea::Administracion, visible: static fn (Actor $context): bool => false),
            new NavigationItem('Consultar', 'core.campuses', 'o-eye', NavigationArea::Administracion, ability: 'viewAny', arguments: [Campus::class]),
        ]);

        $this->actingAs(User::factory()->admin()->create());
        expect($navigation->forRoute('core.campuses', app(Actor::class))->label)->toBe('Consultar')
            ->and($navigation->forRoute('core.campuses')->label)->toBe('Validar');

        $this->actingAs(User::factory()->withRole(Role::Docente)->create());
        app(Actor::class)->refresh();
        expect($navigation->forRoute('core.campuses', app(Actor::class))->label)->toBe('Validar');
    });

    it('a una ruta hija que la entrada declara le da esa entrada: la ficha de un alumno es de Alumnos', function () {
        expect(app(Navigation::class)->forRoute('students.show'))
            ->label->toBe('Alumnos')
            ->area->toBe(NavigationArea::ServiciosEscolares);
    });

    it('no adivina por el prefijo: una ruta que ninguna entrada declara no es de ninguna', function () {
        expect(app(Navigation::class)->forRoute('core.users'))->toBeNull()
            ->and(app(Navigation::class)->forRoute('students.import'))->toBeNull();
    });

    it('no da ninguna para una ruta que no está en el menú', function () {
        expect(app(Navigation::class)->forRoute('login'))->toBeNull()
            ->and(app(Navigation::class)->forRoute('no.existe'))->toBeNull();
    });
});

it('MN-01: el admin ve Académico con la validación, Carga académica por etapas y Administración por propósito', function () {
    $admin = User::factory()->admin()->create();

    expect(navigationGroupsFor($admin, NavigationArea::Academico))->toBe([
        'validacion' => ['Validación de catálogos', 'Avance de validación', 'Validar la carga'],
        'experiencia' => ['Equivalencias de materias'],
    ])->and(navigationGroupsFor($admin, NavigationArea::CargaAcademica))->toBe([
        'propuesta' => ['Propuesta de carrera', 'Bandeja del departamento', 'Demanda por materia', 'Precisión de la proyección'],
        'horarios' => ['Editor de horarios', 'Choques y avance', 'Acuerdos', 'Corridas del motor', 'Reglas de la carga'],
        'asignacion' => ['Carga actual', 'Asignación docente', 'Carga por docente', 'Solicitudes de cambio'],
        'cierre_publicacion' => ['Cierre de la carga', 'Avance del cierre', 'Re-análisis de la carga', 'Versiones publicadas', 'Horarios publicados'],
    ])
        ->and(navigationGroupsFor($admin, NavigationArea::Administracion))->toBe([
            'institucion' => ['Campus', 'Modalidades', 'Periodos', 'Organigrama', 'Personas y puestos'],
            'catalogos' => ['Departamentos', 'Carreras', 'Materias', 'Planes de estudio', 'Edificios', 'Salones', 'Editor del mapa'],
            'datos' => ['Importaciones', 'Oferta del SII', 'Carga contra el SII', 'Alumnos y kárdex del SII'],
            'configuracion' => ['Orden de selección', 'Puestos y permisos', 'Bitácora', 'Avisos y atajos', 'Parámetros', 'Correos y colas', 'Buzones de puesto'],
        ])
        ->and(navigationGroupsFor($admin, NavigationArea::ServiciosEscolares))->toBe(['—' => ['Alumnos', 'Materias por colocar']])
        ->and(navigationGroupsFor($admin, NavigationArea::RecursosHumanos))->toBe(['—' => ['Docentes']]);
});

it('filtra por rol: admin, coordinador y docente ven menús distintos', function () {
    withDemoCatalogNavigation();

    $admin = User::factory()->admin()->create();
    $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create();
    $docente = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    // Presencia y ausencia, no listas exactas: cada módulo nuevo agrega entradas sin romper esta prueba.
    expect(navigationLabelsFor($admin))->toContain('Campus', 'Periodos', 'Saludo', 'Elementos')
        ->and(navigationLabelsFor($coordinador))->toContain('Saludo')->not->toContain('Campus')->not->toContain('Periodos')->not->toContain('Elementos')
        ->and(navigationLabelsFor($docente))->not->toContain('Campus')->not->toContain('Periodos')->not->toContain('Saludo')->not->toContain('Elementos');
});

it('decide por la ability de Gate con la policy del módulo', function () {
    withDemoCatalogNavigation();

    $jefe = User::factory()->withRole(Role::JefeDepartamento, ['campus_id' => $this->campus->id, 'department_id' => departmentKey(10)])->create();

    expect(navigationLabelsFor($jefe))->not->toContain('Elementos')
        ->and(navigationLabelsFor(User::factory()->admin()->create()))->toContain('Elementos');
});

it('no muestra ninguna entrada sin sesión ni a un usuario inactivo', function () {
    expect(navigationLabelsFor(null))->toBe([])
        ->and(navigationLabelsFor(User::factory()->admin()->create(['is_active' => false])))->toBe([]);
});

it('a quien no tiene un rol vigente no le muestra ninguna entrada (solo el Inicio del menú)', function () {
    withDemoCatalogNavigation();

    expect(navigationLabelsFor(User::factory()->create()))->toBe([]);
});

it('toda entrada declarada apunta a una ruta registrada', function () {
    withDemoCatalogNavigation();

    $missing = collect(app(Navigation::class)->items())
        ->reject(fn (NavigationItem $item): bool => Route::has($item->route))
        ->map(fn (NavigationItem $item): string => "{$item->label} → {$item->route}")
        ->all();

    expect($missing)->toBeEmpty(implode(PHP_EOL, $missing));
});

it('se arma una vez para toda la aplicación, no por petición', function () {
    $navigation = app(Navigation::class);

    app()->forgetScopedInstances();

    expect(app(Navigation::class))->toBe($navigation);
});

/**
 * Las áreas del menú de un componente o una página, con el texto de sus entradas, en orden. Cada área es
 * el grupo con su nombre en la columna del menú (sus entradas); Inicio va aparte, en la franja.
 *
 * @return array<string, list<string>>
 */
function menuAreasIn(HTMLDocument $page): array
{
    $areas = [];

    foreach ($page->querySelectorAll('#nexus-menu [role="group"][data-menu-area]') as $group) {
        foreach ($group->querySelectorAll('[data-menu-entry]') as $entry) {
            $areas[$group->getAttribute('aria-label')][] = textOf($entry);
        }
    }

    return $areas;
}

/**
 * El texto de los encabezados de grupo y de las entradas de un área, en el orden de la página.
 *
 * @return list<string>
 */
function menuRowsIn(HTMLDocument $page, string $area): array
{
    return array_map(
        fn (Element $row): string => textOf($row),
        iterator_to_array($page->querySelectorAll("#nexus-menu [data-menu-area=\"{$area}\"] [data-menu-group], #nexus-menu [data-menu-area=\"{$area}\"] a[data-menu-entry]")),
    );
}

describe('menú', function () {
    beforeEach(function () {
        // Validación abierta, carga en curso y otra ya publicada (MN-03, MN-04 y la de «Re-análisis de la carga»): así el
        // menú depende solo del permiso de cada puesto y no lleva la insignia «Oculta»; lo oculto para los demás lo prueba
        // MenuHiddenMarkTest.
        $term = Term::factory()->current()->create(['name' => 'Ene-Jun 2027']);
        CatalogReview::factory()->for($term)->create();
        AcademicLoad::factory()->for($term)->create();
        AcademicLoad::factory()->for($term)->inStatus(LoadStatus::Published)->create(['current_version' => 1]);
    });

    it('muestra al coordinador sus entradas con su enlace, y no las del admin', function () {
        withDemoCatalogNavigation();
        $this->actingAs(User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create());

        $page = domOf(Livewire::test('core::components.navigation'));

        expect(menuAreasIn($page))->toBe(['Mi espacio' => ['Resumen'], 'Académico' => ['Validar la carga'], 'Carga académica' => ['Propuesta de carrera', 'Demanda por materia', 'Editor de horarios', 'Choques y avance', 'Corridas del motor', 'Solicitudes de cambio', 'Re-análisis de la carga', 'Horarios publicados'], 'Servicios escolares' => ['Alumnos', 'Saludo']])
            ->and($page->querySelector('a[data-menu-entry][href="'.route('demo-catalog.greeting').'"]')?->hasAttribute('wire:navigate'))->toBeTrue()
            ->and($page->querySelector('a[href="'.route('demo-catalog.ping').'"]'))->toBeNull();
    });

    it('muestra al admin todas las entradas, con los catálogos y las importaciones en Administración', function () {
        withDemoCatalogNavigation();
        $this->actingAs(User::factory()->admin()->create());

        expect(menuAreasIn(domOf(Livewire::test('core::components.navigation'))))
            ->{'Académico'}->toBe(['Validación de catálogos', 'Avance de validación', 'Validar la carga', 'Equivalencias de materias'])
            ->{'Carga académica'}->toContain('Propuesta de carrera', 'Horarios publicados')->not->toContain('Campus', 'Materias', 'Validación de catálogos')
            ->{'Servicios escolares'}->toContain('Alumnos', 'Saludo')
            ->{'Recursos humanos'}->toContain('Docentes', 'Elementos')
            ->{'Administración'}->toBe(['Campus', 'Modalidades', 'Periodos', 'Organigrama', 'Personas y puestos', 'Departamentos', 'Carreras', 'Materias', 'Planes de estudio', 'Edificios', 'Salones', 'Editor del mapa', 'Importaciones', 'Oferta del SII', 'Carga contra el SII', 'Alumnos y kárdex del SII', 'Orden de selección', 'Puestos y permisos', 'Bitácora', 'Avisos y atajos', 'Parámetros', 'Correos y colas', 'Buzones de puesto']);
    });

    it('muestra al docente «Carga Semestre Actual» y «Oferta Académica» en Mi espacio, sin grupo (MN-05, desde el 20 de noviembre de 2026)', function () {
        withDemoCatalogNavigation();
        $docente = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
        Teacher::factory()->create(['user_id' => $docente->id]);
        $this->actingAs($docente);

        expect(menuAreasIn(domOf(Livewire::test('core::components.navigation'))))->toBe(['Mi espacio' => ['Resumen', 'Carga Semestre Actual', 'Oferta Académica']]);
    });

    it('Inicio va aparte, primero en la franja y fuera de las áreas, para cualquier usuario activo', function () {
        $this->actingAs(User::factory()->create());

        $page = domOf(Livewire::test('core::components.navigation', ['route' => 'core.campuses']));
        $home = $page->querySelector('#nexus-menu [data-menu-home]');

        expect(menuAreasIn($page))->toBe([])
            ->and($home?->localName)->toBe('a')
            ->and($home->getAttribute('href'))->toBe(route('home'))
            ->and($home->getAttribute('aria-label'))->toBe('Inicio')
            ->and($home->getAttribute('data-tip'))->toBe('Inicio')
            ->and($home->getAttribute('data-menu-flip'))->toBe('icon')
            ->and($home->hasAttribute('wire:navigate'))->toBeTrue()
            ->and($home->hasAttribute('aria-current'))->toBeFalse()
            ->and($home->closest('[data-menu-area]'))->toBeNull()
            ->and($page->querySelector('#nexus-menu [data-menu-flip="icon"]'))->toBe($home);
    });

    it('MN-07: en Inicio, Inicio lleva aria-current y no hay columna de ninguna área ni icono marcado', function () {
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation', ['route' => 'home']));
        $current = $page->querySelectorAll('#nexus-menu [aria-current]');

        expect($current)->toHaveCount(1)
            ->and($current->item(0)->hasAttribute('data-menu-home'))->toBeTrue()
            ->and($current->item(0)->getAttribute('aria-current'))->toBe('page')
            ->and($page->querySelector('#nexus-menu [role="group"][data-current]'))->toBeNull()
            ->and($page->querySelector('#nexus-menu[data-bare]'))->not->toBeNull()
            ->and($page->querySelector('#nexus-menu [data-menu-flip="icon"][data-area-current]'))->toBeNull();
    });

    it('MN-07: el Inicio reserva solo la franja de iconos; otra pantalla conserva su columna', function () {
        $this->actingAs(User::factory()->admin()->create());

        $home = $this->get('/')->assertOk()->getContent();
        $other = $this->get(route('core.campuses'))->assertOk()->getContent();

        expect($home)->toContain('[--shown-w:64px]')->not->toContain('[--shown-w:var(--menu-w)]')
            ->and($home)->toContain('[--column-display:none]')->not->toContain('data-current=""')
            ->and($other)->toContain('[--shown-w:var(--menu-w)]')->not->toContain('[--shown-w:64px]')
            ->and($other)->toContain('[--column-display:flex]')
            ->and(domOf($other)->querySelector('#nexus-menu [role="group"][data-current]'))->not->toBeNull();
    });

    it('fuera de Inicio, se marca el icono del área de la pantalla y solo ese', function () {
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation', ['route' => 'core.campuses']));
        $marked = $page->querySelectorAll('#nexus-menu [data-menu-flip="icon"][data-area-current]');

        expect($marked)->toHaveCount(1)
            ->and($marked->item(0)->getAttribute('aria-label'))->toBe('Administración')
            ->and($page->querySelector('#nexus-menu [data-menu-home]')->hasAttribute('aria-current'))->toBeFalse();
    });

    it('en la página, el coordinador no ve las entradas de Campus ni de Importaciones', function () {
        $this->actingAs(User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create());

        $menu = domOf($this->get('/')->assertOk())->getElementById('nexus-menu');

        // MN-10: el coordinador ya no ve el menú por áreas con Inicio, sino la columna por puesto con «Mi puesto».
        expect(textOf($menu))->toContain('Mi puesto')->not->toContain('Campus')->not->toContain('Importaciones')
            ->and($menu->querySelector('[data-menu-area="administracion"]'))->toBeNull()
            ->and($menu->querySelector('a[href="'.route('core.campuses').'"]'))->toBeNull()
            ->and($menu->querySelector('a[href="'.route('imports.wizard').'"]'))->toBeNull();
    });

    it('agrupa las entradas bajo el nombre de su área, en el orden del menú', function () {
        app()->instance(Navigation::class, handBuiltNavigation());
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation'));

        expect(menuAreasIn($page))->toBe([
            'Académico' => ['Propuestas', 'Avisos'],
            'Recursos humanos' => ['Plantilla'],
            'Administración' => ['Cargas'],
        ])
            ->and(array_map(fn (Element $name): string => textOf($name), iterator_to_array($page->querySelectorAll('[data-menu-area] [data-menu-flip="name"]'))))
            ->toBe(['Académico', 'Recursos humanos', 'Administración'])
            ->and(array_map(fn (Element $icon): string => $icon->getAttribute('aria-label'), iterator_to_array($page->querySelectorAll('[data-menu-area] [data-menu-flip="icon"]'))))
            ->toBe(['Académico', 'Recursos humanos', 'Administración']);
    });

    it('no muestra el área de las entradas que el rol no ve', function () {
        app()->instance(Navigation::class, handBuiltNavigation());
        $this->actingAs(User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create());

        $page = domOf(Livewire::test('core::components.navigation'));

        expect(menuAreasIn($page))->toBe([
            'Académico' => ['Avisos'],
            'Administración' => ['Cargas'],
        ])
            ->and($page->querySelector('[data-menu-area="recursos_humanos"]'))->toBeNull();
    });

    it('MN-01: con dos grupos o más y ocho entradas o más, cada grupo lleva su encabezado antes de sus entradas', function () {
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation'));

        // Académico tiene dos grupos pero menos de ocho entradas, así que es una lista plana; Carga académica lleva sus encabezados.
        expect(menuRowsIn($page, 'academico'))->toBe(['Validación de catálogos', 'Avance de validación', 'Validar la carga', 'Equivalencias de materias'])
            ->and(menuRowsIn($page, 'carga_academica'))->toBe([
                'Propuesta', 'Propuesta de carrera', 'Bandeja del departamento', 'Demanda por materia', 'Precisión de la proyección',
                'Horarios', 'Editor de horarios', 'Choques y avance', 'Acuerdos', 'Corridas del motor', 'Reglas de la carga',
                'Asignación', 'Carga actual', 'Asignación docente', 'Carga por docente', 'Solicitudes de cambio',
                'Cierre y publicación', 'Cierre de la carga', 'Avance del cierre', 'Re-análisis de la carga', 'Versiones publicadas', 'Horarios publicados',
            ])
            ->and(array_map(fn (Element $heading): string => $heading->getAttribute('data-menu-group'), iterator_to_array($page->querySelectorAll('[data-menu-area="administracion"] [data-menu-group]'))))
            ->toBe(['institucion', 'catalogos', 'datos', 'configuracion'])
            ->and($page->querySelector('[data-menu-group="datos"]')->getAttribute('data-menu-flip'))->toBe('heading');
    });

    it('MN-01: con menos entradas, el área es una lista plana en el orden de sus grupos, sin encabezados', function () {
        // El coordinador ya tiene ocho entradas con «Re-análisis de la carga» (fase 8), así que lleva encabezados; la lista
        // plana se ve con el docente, que tiene menos de ocho.
        $this->actingAs(User::factory()->withRole(Role::Docente)->create());

        $page = domOf(Livewire::test('core::components.navigation'));

        expect($page->querySelector('#nexus-menu [data-menu-group]'))->toBeNull();
    });

    it('MN-01: el coordinador, con ocho entradas en Carga académica, ya ve los encabezados de sus grupos', function () {
        $this->actingAs(User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create());

        $page = domOf(Livewire::test('core::components.navigation'));

        expect(menuRowsIn($page, 'carga_academica'))->toBe([
            'Propuesta', 'Propuesta de carrera', 'Demanda por materia',
            'Horarios', 'Editor de horarios', 'Choques y avance', 'Corridas del motor',
            'Asignación', 'Solicitudes de cambio',
            'Cierre y publicación', 'Re-análisis de la carga', 'Horarios publicados',
        ]);
    });

    it('marca la entrada de la pantalla actual con aria-current y solo a ella', function () {
        $this->actingAs(User::factory()->admin()->create());

        $current = domOf(Livewire::test('core::components.navigation', ['route' => 'core.campuses']))
            ->querySelectorAll('#nexus-menu [aria-current="page"]');

        expect($current)->toHaveCount(1)
            ->and(textOf($current->item(0)))->toBe('Campus');
    });

    it('en la página, marca la entrada de la ruta que se pidió', function () {
        $this->actingAs(User::factory()->admin()->create());

        $current = domOf($this->get(route('imports.wizard'))->assertOk())->querySelectorAll('#nexus-menu [aria-current="page"]');

        expect($current)->toHaveCount(1)
            ->and(textOf($current->item(0)))->toBe('Importaciones');
    });

    it('en una pantalla hija, marca la entrada de su listado como ubicación y no como la página', function () {
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation', ['route' => 'students.show']));

        expect($page->querySelectorAll('#nexus-menu [aria-current="page"]'))->toHaveCount(0)
            ->and(textOf($page->querySelector('#nexus-menu [aria-current="true"]')))->toBe('Alumnos')
            // Se ve igual que la entrada activa: fondo, negritas y el punto de «estás aquí».
            ->and($page->querySelector('#nexus-menu [aria-current="true"]')->hasAttribute('data-active'))->toBeTrue();
    });

    it('el área actual es la de la pantalla; si la pantalla no está en el menú, la primera', function (string $route, string $area) {
        $this->actingAs(User::factory()->admin()->create());

        $current = domOf(Livewire::test('core::components.navigation', ['route' => $route]))
            ->querySelectorAll('#nexus-menu [role="group"][data-menu-area][data-current]');

        expect($current)->toHaveCount(1)
            ->and($current->item(0)->getAttribute('aria-label'))->toBe($area);
    })->with([
        'Campus' => ['core.campuses', 'Administración'],
        'Materias' => ['academic.subjects', 'Administración'],
        'Importaciones' => ['imports.wizard', 'Administración'],
        'Editor de horarios' => ['scheduling.editor', 'Carga académica'],
        'Alumnos' => ['students.index', 'Servicios escolares'],
        'la ficha de un alumno, hija de Alumnos' => ['students.show', 'Servicios escolares'],
        'fuera del menú' => ['user-password.edit', 'Académico'],
    ]);

    it('si el área de la pantalla no es visible para el usuario, el área actual es la primera que ve', function () {
        $this->actingAs(User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create());

        $page = domOf(Livewire::test('core::components.navigation', ['route' => 'imports.wizard']));
        $current = $page->querySelectorAll('#nexus-menu [role="group"][data-menu-area][data-current]');

        expect($current)->toHaveCount(1)
            ->and($current->item(0)->getAttribute('aria-label'))->toBe('Académico')
            ->and($page->querySelector('[aria-current="page"]'))->toBeNull();
    });

    it('trae el buscador y el aviso de «Sin resultados», oculto mientras no se busca', function () {
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation'));
        $empty = $page->querySelector('#nexus-menu [data-menu-empty]');

        expect($page->querySelector('#nexus-menu input[type="search"]')?->getAttribute('aria-label'))->toBe('Buscar en el menú')
            ->and(textOf($empty))->toBe('Sin resultados')
            ->and($empty->hasAttribute('hidden'))->toBeTrue();
    });

    it('la franja y la columna son dos contenedores: los iconos en la franja y lo demás en la columna', function () {
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation'));
        $rail = $page->querySelector('#nexus-menu [data-menu-rail]');
        $column = $page->querySelector('#nexus-menu [data-menu-column]');

        expect($rail->querySelectorAll('[data-menu-flip]')->length)->toBe($rail->querySelectorAll('[data-menu-flip="icon"]')->length)
            ->and($column->querySelector('[data-menu-flip="icon"]'))->toBeNull()
            ->and($column->querySelectorAll('a[data-menu-entry]')->length)->toBe($page->querySelectorAll('#nexus-menu a[data-menu-entry]')->length);
    });

    it('da a cada elemento su lugar en la retícula de cinco columnas y en la de tres', function () {
        $group = fn (string $prefix, NavigationGroup $group, int $count): array => array_map(
            fn (int $index): NavigationItem => testEntry($prefix.$index, $group->area(), $group),
            range(1, $count),
        );

        app()->instance(Navigation::class, new Navigation([
            ...$group('P', NavigationGroup::Propuesta, 2),
            ...$group('H', NavigationGroup::Horarios, 2),
            ...$group('A', NavigationGroup::Asignacion, 2),
            ...$group('X', NavigationGroup::CierrePublicacion, 2),
            testEntry('S1', NavigationArea::ServiciosEscolares),
            testEntry('R1', NavigationArea::RecursosHumanos),
            ...$group('I', NavigationGroup::Institucion, 4),
            ...$group('C', NavigationGroup::Catalogos, 4),
        ]));
        $this->actingAs(User::factory()->admin()->create());

        $page = domOf(Livewire::test('core::components.navigation', ['route' => 'login']));
        $styleOf = fn (string $selector): string => $page->querySelector("#nexus-menu {$selector}")->getAttribute('style');

        // Carga académica abarca dos columnas; Servicios escolares y Recursos humanos se apilan en la tercera.
        // Administración va en la cuarta con cinco columnas y, con tres, baja a la primera, en el renglón 14.
        expect($styleOf('[data-menu-area="carga_academica"] [data-menu-flip="name"]'))->toBe('--oc: 1; --or: 3; --os: 2; --oc3: 1; --or3: 3; --os3: 2')
            ->and($styleOf('[data-menu-area="carga_academica"] [data-menu-flip="icon"]'))->toBe('--oc: 1; --or: 3; --os: 1; --oc3: 1; --or3: 3; --os3: 1')
            ->and($styleOf('[data-menu-group="cierre_publicacion"]'))->toBe('--oc: 2; --or: 4; --os: 1; --oc3: 2; --or3: 4; --os3: 1')
            ->and($styleOf('a[data-label="R1"]'))->toBe('--oc: 3; --or: 7; --os: 1; --oc3: 3; --or3: 7; --os3: 1')
            ->and($styleOf('[data-menu-area="administracion"] [data-menu-flip="icon"]'))->toBe('--oc: 4; --or: 3; --os: 1; --oc3: 1; --or3: 14; --os3: 1')
            ->and($styleOf('[data-menu-group="catalogos"]'))->toBe('--oc: 4; --or: 9; --os: 1; --oc3: 1; --or3: 20; --os3: 1')
            ->and($styleOf('a[data-label="C4"]'))->toBe('--oc: 4; --or: 13; --os: 1; --oc3: 1; --or3: 24; --os3: 1');
    });
});

/**
 * El icono de un área en el menú de una página: el enlace que viaja entre la franja y su columna.
 */
function areaIconIn(HTMLDocument $page, string $area): ?Element
{
    return $page->querySelector('#nexus-menu [data-menu-area="'.$area.'"] [data-menu-flip="icon"]');
}

/*
| Los iconos de área (DESIGN.md, "Navigation"): un clic lleva a la última página que visitaste del área,
| con su consulta, o a su primera entrada si no has visitado ninguna; el del área actual, a su primera
| entrada. No abren el menú: eso es de la liebre, Ctrl K y el buscador de la banda.
*/
describe('iconos de área', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->admin()->create());
    });

    it('cada icono es un enlace con el nombre de su área, que navega y no abre el menú', function () {
        $page = domOf($this->get(route('home'))->assertOk());
        $icon = areaIconIn($page, 'administracion');

        expect($icon?->localName)->toBe('a')
            ->and($icon->getAttribute('aria-label'))->toBe('Administración')
            ->and($icon->getAttribute('data-tip'))->toBe('Administración')
            ->and($icon->hasAttribute('wire:navigate'))->toBeTrue()
            ->and($icon->hasAttribute('aria-hidden'))->toBeFalse()
            ->and($page->saveHtml($icon))->not->toContain('openMenu');
    });

    it('sin visitas, el icono de un área lleva a su primera entrada visible', function () {
        $page = domOf($this->get(route('home'))->assertOk());

        expect(areaIconIn($page, 'servicios_escolares')->getAttribute('href'))->toBe(route('students.index'))
            ->and(areaIconIn($page, 'administracion')->getAttribute('href'))->toBe(route('core.campuses'));
    });

    it('desde otra área, el icono lleva a la última página que visitaste del área, con su consulta', function () {
        $this->get(route('core.campuses', ['search' => 'norte']))->assertOk();
        $this->get(route('academic.subjects', ['search' => 'cal']))->assertOk();

        $page = domOf($this->get(route('students.index'))->assertOk());

        expect(areaIconIn($page, 'administracion')->getAttribute('href'))->toBe(route('academic.subjects', ['search' => 'cal'], false));
    });

    it('guarda la página con una sola barra al inicio: una petición a //campus no deja un enlace a otro host', function () {
        $this->get(route('home'))->assertOk();
        app(RecentPages::class)->remember('core.campuses', '//campus?search=norte');

        expect(app(RecentPages::class)->last(NavigationArea::Administracion))->toBe('/campus?search=norte');
    });

    it('MN-01: una página anotada en un área de la que su entrada ya salió no se ofrece en esa área', function () {
        $this->get(route('home'))->assertOk();
        session()->put('core.recent_pages.academico', ['route' => 'core.campuses', 'uri' => '/campus']);

        expect(app(RecentPages::class)->last(NavigationArea::Academico))->toBeNull();
    });

    it('lo que se anotó como texto, antes de guardar la ruta, se ignora', function () {
        $this->get(route('home'))->assertOk();
        session()->put('core.recent_pages.administracion', '/campus');

        expect(app(RecentPages::class)->last(NavigationArea::Administracion))->toBeNull();
    });

    it('una pantalla hija cuenta como página de su área: la ficha de un alumno, con su pestaña', function () {
        $uri = route('students.show', ['student' => Student::factory()->create(), 'tab' => 'kardex'], false);
        $this->get($uri)->assertOk();

        $page = domOf($this->get(route('home'))->assertOk());

        expect(areaIconIn($page, 'servicios_escolares')->getAttribute('href'))->toBe($uri);
    });

    it('el icono del área actual lleva a su primera entrada, aunque estés en otra página del área', function () {
        $page = domOf($this->get(route('academic.subjects', ['search' => 'cal']))->assertOk());

        expect(areaIconIn($page, 'administracion')->getAttribute('href'))->toBe(route('core.campuses'));
    });

    it('no recuerda una página cuya entrada el usuario no ve', function () {
        app()->instance(Navigation::class, new Navigation([
            new NavigationItem('Alumnos', 'students.index', 'o-academic-cap', NavigationArea::ServiciosEscolares),
            new NavigationItem('Oculta', 'core.campuses', 'o-eye-slash', NavigationArea::Administracion,
                visible: static fn (): bool => false),
            new NavigationItem('Importaciones', 'imports.wizard', 'o-arrow-up-tray', NavigationArea::Administracion),
        ]));

        $this->get(route('core.campuses'))->assertOk();

        $page = domOf($this->get(route('home'))->assertOk());

        expect(areaIconIn($page, 'administracion')->getAttribute('href'))->toBe(route('imports.wizard'));
    });

    it('al cambiar el periodo activo, olvida las páginas que visitaste', function () {
        $term = Term::factory()->create();
        // Una página de Administración que no es su principal: si no se olvidara, el icono llevaría a ella.
        $this->get(route('academic.subjects', ['search' => 'cal']))->assertOk();

        Livewire::test('core::components.context-switcher')
            ->set('loadTermId', $term->id)
            ->call('applyLoad')
            ->assertHasNoErrors();

        $page = domOf($this->get(route('students.index'))->assertOk());

        expect(areaIconIn($page, 'administracion')->getAttribute('href'))->toBe(route('core.campuses'));
    });
});

it('MN-13: una entrada cerrada se ve en gris, sin enlace y con su motivo, en los dos menús', function () {
    $user = User::factory()->withRole(Role::Docente)->create();
    Teacher::factory()->create(['user_id' => $user->id]);
    $this->actingAs($user);

    foreach (['core::components.navigation', 'core::components.position-navigation'] as $menu) {
        $page = domOf(Livewire::test($menu));
        $entry = $page->querySelector('[data-label="Oferta Académica"]');

        expect($entry?->localName)->toBe('span')
            ->and($entry->getAttribute('aria-disabled'))->toBe('true')
            ->and($entry->getAttribute('title'))->toBe('Se abre durante la orden de selección')
            ->and($page->querySelector('a[href="'.route('staffing.offer').'"]'))->toBeNull()
            ->and($page->querySelector('a[data-label="Carga Semestre Actual"]')?->getAttribute('href'))->toBe(route('staffing.my-load'));
    }
});
