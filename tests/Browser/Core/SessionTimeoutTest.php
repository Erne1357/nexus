<?php

use App\Modules\Core\Authorization\SessionTimeout;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;

/*
| AC-25 en el navegador: cuando se cumple el plazo sin actividad, la pestaña va al login con el aviso, sin diálogos del
| navegador (ADR-0023). El servidor de pruebas corre en este mismo proceso, así que `travel()` le adelanta el reloj: la
| sesión ya pasó su plazo y la cuenta regresiva del navegador todavía no; se prueban los dos caminos que no esperan a la
| cuenta, que usan la misma pregunta al servidor: volver a la pestaña y una acción de Livewire.
*/

beforeEach(function () {
    Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    User::factory()->admin()->create(['username' => 'admin', 'name' => 'Ana Admin']);
});

function signInForIdle()
{
    return visit('/login')
        ->fill('username', 'admin')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/')
        ->assertScript('window.Alpine?.$data(document.body).menuOpen === false');
}

/**
 * Espera a que la pestaña llegue al login con el aviso. `assertSee` y `waitForText` no esperan: miran la página de ese
 * instante, y el aviso llega después de la pregunta al servidor y de la navegación, que el `script()` no aguarda. Se
 * pregunta por el contenido hasta 15 segundos (y se tolera la página que está cambiando).
 */
function waitForIdleLogin($page): void
{
    for ($i = 0; $i < 75; $i++) {
        try {
            if (str_contains($page->content(), SessionTimeout::NOTICE)) {
                return;
            }
        } catch (Throwable) {
            // La navegación está en curso: se vuelve a preguntar.
        }

        $page->wait(0.2);
    }
}

/**
 * Guarda en `window.__passive` la marca de fondo de cada petición de Livewire.
 */
function watchLivewireRequests(): string
{
    return <<<'JS'
        (() => {
            window.__passive = [];

            const realFetch = window.fetch.bind(window);
            window.fetch = (input, init) => {
                const url = typeof input === 'string' ? input : (input?.url ?? '');

                if (url.includes('/livewire') && url.includes('update')) {
                    window.__passive.push(init?.headers?.['X-Nexus-Passive'] ?? null);
                }

                return realFetch(input, init);
            };
        })()
    JS;
}

/** Vuelve a pintar el primer componente de la página y espera su respuesta. */
const REFRESH_FIRST_COMPONENT = <<<'JS'
    window.Livewire.find(document.querySelector('[wire\\:id]').getAttribute('wire:id')).$refresh()
JS;

it('AC-25: la página lleva el límite de la sesión y una petición de Livewire sin actividad va de fondo', function () {
    $page = signInForIdle();
    $page->script(watchLivewireRequests());

    $page->assertScript('document.querySelector(\'meta[name="nexus-session-timeout"]\').content', '900');

    // La primera se lleva lo que el navegador haya contado como actividad al cargar (un movimiento del ratón); la segunda ya no tiene nada nuevo.
    $page->script(REFRESH_FIRST_COMPONENT);
    $page->script(REFRESH_FIRST_COMPONENT);
    $page->assertScript('window.__passive.length >= 2 && window.__passive.at(-1) === "1"');

    $page->script("document.dispatchEvent(new Event('keydown'))");
    $page->script(REFRESH_FIRST_COMPONENT);
    $page->assertScript('window.__passive.at(-1) === null')
        ->assertNoJavaScriptErrors();
});

it('AC-25: al volver a la pestaña después del plazo sin actividad, va al login con el aviso', function () {
    $page = signInForIdle();

    $this->travel(16)->minutes();
    $page->script("document.dispatchEvent(new Event('visibilitychange'))");

    waitForIdleLogin($page);

    $page->assertSee(SessionTimeout::NOTICE)
        ->assertPathIs('/login')
        ->assertNoJavaScriptErrors();
});

it('AC-25: una acción de Livewire después del plazo sin actividad va al login con el aviso, sin diálogos', function () {
    $page = signInForIdle();
    $page->script(<<<'JS'
        window.__nativeDialogs = 0;
        window.confirm = () => { window.__nativeDialogs++; return false; };
        window.alert = () => { window.__nativeDialogs++; };
    JS);

    $this->travel(16)->minutes();
    // Sin esperar la respuesta: con el 419, la promesa de Livewire no se cumple.
    $page->script('setTimeout(() => '.REFRESH_FIRST_COMPONENT.', 0)');

    waitForIdleLogin($page);

    $page->assertSee(SessionTimeout::NOTICE)
        ->assertPathIs('/login')
        ->assertDontSee('La página venció');
});
