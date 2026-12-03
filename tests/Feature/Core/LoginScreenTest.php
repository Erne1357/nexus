<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\LoginNotice;
use App\Modules\Core\Models\LoginShortcut;
use App\Modules\Core\Models\User;
use Dom\Element;

/*
| La pantalla de acceso G (tarea 1.17) con credencial (tarea 1.23): avisos del carrusel (LG-01), los logos en placas, la
| credencial con la ficha vacía y el formulario, y los atajos en su reverso (LG-02).
*/

it('LG-01: muestra los avisos vigentes y no los vencidos ni los inactivos', function () {
    $this->travelTo('2026-11-05 10:00');
    LoginNotice::factory()->create(['title' => 'Reinscripciones Ene–Jun 2027']);
    LoginNotice::factory()->create(['title' => 'Aviso vencido', 'ends_at' => '2026-11-01']);
    LoginNotice::factory()->create(['title' => 'Aviso apagado', 'is_active' => false]);

    $this->get('/login')
        ->assertOk()
        ->assertSee('Reinscripciones Ene–Jun 2027')
        ->assertDontSee('Aviso vencido')
        ->assertDontSee('Aviso apagado');
});

it('LG-01: sin avisos vigentes deja la foto del edificio sin carrusel', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('aria-label="Avisos"', false)
        ->assertDontSee('aria-roledescription="aviso"', false)
        ->assertDontSee('Aviso 1 de');
});

it('LG-02: sin atajos activos no muestra el botón de atajos', function () {
    LoginShortcut::factory()->create(['title' => 'Sitio apagado', 'is_active' => false]);

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('Atajos')
        ->assertDontSee('Sitio apagado');
});

it('LG-02: con atajos activos muestra el botón y la lista en el reverso de la credencial, fuera del alcance del teclado', function () {
    LoginShortcut::factory()->create(['title' => 'Sitio del TecNM', 'url' => 'https://www.tecnm.mx']);

    $page = domOf($this->get('/login')->assertOk());
    $back = $page->querySelector('#login-shortcuts');

    expect($page->querySelector('button[aria-controls="login-shortcuts"]'))->not->toBeNull()
        ->and($back)->not->toBeNull()
        ->and($back->hasAttribute('inert'))->toBeTrue()
        ->and(textOf($back))->toContain('Sitio del TecNM')
        ->and($back->querySelector('a[href="https://www.tecnm.mx"]'))->not->toBeNull();
});

it('LG-02: sin atajos activos la credencial no tiene reverso', function () {
    expect(domOf($this->get('/login')->assertOk())->querySelector('#login-shortcuts'))->toBeNull();
});

it('muestra los logos en placas, y la credencial con la marca, la ficha vacía y el formulario', function () {
    $page = domOf($this->get('/login')->assertOk());
    $front = $page->querySelector('article[aria-labelledby="login-badge-title"]');

    expect($page->querySelectorAll('[data-login-plate] [role="img"]'))->toHaveCount(2)
        ->and($page->querySelector('[data-login-plate] [aria-label="Tecnológico Nacional de México"]'))->not->toBeNull()
        ->and($page->querySelector('[data-login-plate] [aria-label="Instituto Tecnológico de Ciudad Juárez"]'))->not->toBeNull()
        ->and($front)->not->toBeNull()
        ->and(textOf($front->querySelector('h1')))->toBe('Nexus')
        ->and(textOf($front->querySelector('dl')))->toBe('Nombre Puesto Usuario Periodo')
        ->and($front->querySelector('form[action="'.route('login.store').'"] input[name="username"]'))->not->toBeNull()
        ->and($front->querySelector('form input[name="password"]'))->not->toBeNull();
});

it('la banda a la que llega la credencial tiene las medidas de la banda de la aplicación', function () {
    Campus::factory()->create(['code' => 'C2']);
    $template = domOf($this->get('/login')->assertOk())->querySelector('template[x-ref="band"]');
    $arrival = domOf($template->innerHTML);
    $band = domOf($this->actingAs(User::factory()->admin()->create())->get('/')->assertOk());

    // Solo lo que decide el tamaño y el lugar: alto, ancho, separaciones, rellenos y letra, por ancho de pantalla.
    $sizes = fn (?Element $element): array => collect(preg_split('/\s+/', $element?->getAttribute('class') ?? ''))
        ->filter(fn (string $class): bool => preg_match('/^(max-(md|desktop):)?(h|w|size|gap|pe|ps|px|text|tracking)-/', $class) === 1)
        ->sort()->values()->all();
    $pairs = [
        ['header', '[data-arrival="hare"]', 'parent'],
        ['#nexus-hare', '[data-arrival="hare"]', null],
        ['[data-hare-mark]', '[data-arrival="hare"] > span', null],
        ['header > a', '[data-arrival="wordmark"]', null],
        ['#nexus-credential-toggle', '[data-arrival="avatar"]', 'parent'],
        ['#nexus-credential-toggle > span', '[data-arrival="avatar"]', null],
        // Lo que no vuela pero ocupa su lugar, para que la credencial caiga donde estará.
        ['nav[aria-label="Ruta"]', '[data-arrival="route"]', null],
        ['[data-testid="menu-search-trigger"]', '[data-arrival="search"]', null],
        ['button[aria-label="Buscar"]', '[data-arrival="search-icon"]', null],
        ['[data-testid="bell-placeholder"]', '[data-arrival="bell"]', null],
    ];

    foreach ($pairs as [$real, $copy, $parent]) {
        $copied = $arrival->querySelector($copy);
        expect($sizes($parent ? $copied?->parentElement : $copied))->not->toBe([])->toBe($sizes($band->querySelector($real)));
    }
});

it('LG-03: el login muestra la diapositiva oficial con el nombre completo de Nexus y el aviso de derechos, sin avisos y sin puntos', function () {
    $page = domOf($this->get('/login')->assertOk());
    $slide = $page->querySelector('[data-testid="login-official-slide"]');

    expect($slide)->not->toBeNull()
        ->and(textOf($slide))->toContain('Nexus — Sistema Integral de Información del ITCJ')
        ->and(textOf($slide))->toContain('© 2026 Instituto Tecnológico de Ciudad Juárez | Nexus. Todos los derechos reservados | Centro de Cómputo')
        ->and($slide->parentElement->parentElement->getAttribute('data-testid'))->toBe('login-placa')
        ->and($page->querySelector('[data-login-photos] img'))->not->toBeNull()
        ->and($page->querySelector('button[aria-label^="Diapositiva"]'))->toBeNull();
});

it('LG-03: con avisos activos la diapositiva oficial es la primera y los puntos la cuentan', function () {
    LoginNotice::factory()->create(['title' => 'Reinscripciones Ene–Jun 2027']);

    $page = domOf($this->get('/login')->assertOk());
    $slides = $page->querySelectorAll('[data-testid="login-placa"] [role="group"]');

    expect($slides)->toHaveCount(2)
        ->and($slides[0]->getAttribute('data-testid'))->toBe('login-official-slide')
        ->and(textOf($slides[1]))->toContain('Reinscripciones Ene–Jun 2027')
        ->and($page->querySelectorAll('button[aria-label^="Diapositiva"]'))->toHaveCount(2);
});

it('LG-03: la placa es chica, horizontal y va abajo a la izquierda; con avisos lleva puntos con zona de toque de 44 px', function () {
    LoginNotice::factory()->create(['title' => 'Reinscripciones Ene–Jun 2027']);

    $page = domOf($this->get('/login')->assertOk());
    $placa = $page->querySelector('[data-testid="login-placa"]');
    $classes = $placa->getAttribute('class');

    expect($classes)->toContain('lg:left-[')->toContain('lg:bottom-[')->toContain('bottom-3')
        ->and($classes)->not->toContain('top-')
        ->and($placa->querySelectorAll('button[aria-label^="Diapositiva"]'))->toHaveCount(2)
        ->and($placa->querySelector('button[aria-label^="Diapositiva"]')->getAttribute('class'))->toContain('h-11');
});

it('LG-03: el aviso con enlace lleva «Ver más» (solo en escritorio) y abre en otra pestaña; sin enlace no lleva enlace', function () {
    LoginNotice::factory()->create(['title' => 'Con enlace', 'link_url' => 'https://www.tecnm.mx']);
    LoginNotice::factory()->create(['title' => 'Sin enlace', 'link_url' => null]);

    $page = domOf($this->get('/login')->assertOk());
    $groups = $page->querySelectorAll('[data-testid="login-placa"] [role="group"]');
    $link = $groups[1]->querySelector('a');

    expect($link->getAttribute('href'))->toBe('https://www.tecnm.mx')
        ->and($link->getAttribute('target'))->toBe('_blank')
        ->and(textOf($link))->toContain('Con enlace')->toContain('Ver más')
        ->and($link->innerHTML)->toContain('max-lg:hidden')
        ->and($groups[2]->querySelector('a'))->toBeNull()
        ->and(textOf($groups[2]))->toContain('Sin enlace');
});

it('LG-03: el título de la pestaña lleva el nombre completo de Nexus y el aviso de privacidad sigue a la vista', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('<title>Iniciar sesión · Nexus — Sistema Integral de Información del ITCJ</title>', false)
        ->assertSee('data-testid="login-privacy-notice"', false)
        ->assertSee(route('privacy-notice'), false);
});
