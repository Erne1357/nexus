<?php

use App\Modules\AcademicLoad\Exports\PublishedPdf;
use App\Modules\Core\Links\EntityLinks;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AssignedSurface;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\View\ViewException;

/*
| Las piezas del lenguaje de la carga (tarea 1.121; DESIGN.md, «Lenguaje de la carga»): los enlaces de entidad
| (`x-core::entity-link` y sus envolturas de docente, salón y materia), el faltante, la etiqueta de carrera, la referencia
| al grupo, la ficha de sesión, el choque y la superficie «asignado». Cada una con y sin destino, con y sin dato, y con los
| tokens de tema que cambian solos en el tema oscuro.
*/

beforeEach(function () {
    // Enlaces de prueba: el docente, el salón y la materia «abiertos» tienen destino; los demás no.
    $links = new EntityLinks;
    $links->register(EntityType::Teacher, fn (array $ids): array => array_intersect_key(['t-open' => '/docentes/t-open'], array_flip($ids)));
    $links->register(EntityType::Room, fn (array $ids): array => array_intersect_key(['r-open' => '/?lugar=s:703'], array_flip($ids)));
    $links->register(EntityType::Subject, fn (array $ids): array => array_intersect_key(['s-open' => '/materias?q=AED-1285'], array_flip($ids)));
    app()->instance(EntityLinks::class, $links);
    app()->forgetScopedInstances();

    $this->actingAs(User::factory()->create());
});

/**
 * Lo que pinta una plantilla, como documento para revisar con selectores.
 */
function loadLanguageDom(string $template, array $data = []): HTMLDocument
{
    $html = (string) test()->blade($template, $data);

    return HTMLDocument::createFromString("<!DOCTYPE html><body>{$html}</body>", LIBXML_NOERROR);
}

/**
 * Las clases de un elemento como lista.
 *
 * @return list<string>
 */
function loadLanguageClasses(?Element $element): array
{
    return preg_split('/\s+/', trim((string) $element?->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY);
}

describe('enlace de entidad', function () {
    it('LV-02: con destino es un enlace con wire:navigate y subrayado punteado', function () {
        $link = loadLanguageDom('<x-core::entity-link label="703" url="/?lugar=s:703" mono />')->querySelector('a');

        expect($link->getAttribute('href'))->toBe('/?lugar=s:703')
            ->and($link->hasAttribute('wire:navigate'))->toBeTrue()
            ->and(textOf($link))->toBe('703')
            ->and(loadLanguageClasses($link))->toContain('underline', 'decoration-dotted', 'font-mono', 'font-semibold');
    });

    it('LV-02: sin destino es texto con el mismo estilo, sin subrayado y sin enlace', function () {
        $dom = loadLanguageDom('<x-core::entity-link label="703" mono />');
        $text = $dom->querySelector('span');

        expect($dom->querySelector('a'))->toBeNull()
            ->and(textOf($text))->toBe('703')
            ->and(loadLanguageClasses($text))->toContain('font-mono', 'font-semibold')->not->toContain('underline');
    });

    it('LV-02: con link en false es texto aunque haya destino', function () {
        $dom = loadLanguageDom('<x-core::entity-link label="Ana Ruiz" type="teacher" id="t-open" :link="false" variant="chip" />');

        expect($dom->querySelector('a'))->toBeNull()
            ->and(textOf($dom->querySelector('[data-entity="teacher"]')))->toBe('Ana Ruiz');
    });

    it('rechaza una variante que no existe', function () {
        expect(fn () => (string) test()->blade('<x-core::entity-link label="x" variant="badge" />'))->toThrow(ViewException::class);
    });
});

describe('docente, salón y materia', function () {
    it('LV-02: el docente que se puede abrir es la ficha lila enlazada con el icono de persona', function () {
        $link = loadLanguageDom('<x-core::teacher-link id="t-open" name="Ana Ruiz" />')->querySelector('a[data-entity="teacher"]');

        expect($link->getAttribute('href'))->toBe('/docentes/t-open')
            ->and(textOf($link))->toBe('Ana Ruiz')
            ->and($link->querySelector('svg')?->getAttribute('aria-hidden'))->toBe('true')
            ->and(loadLanguageClasses($link))->toContain('rounded-full', 'border-assigned-border/45', 'text-assigned-content', 'hover:bg-assigned');
    });

    it('LV-02: el docente que no se puede abrir es la misma ficha como texto, sin estilo de enlace', function () {
        $dom = loadLanguageDom('<x-core::teacher-link id="t-closed" name="Luis Paz" />');
        $chip = $dom->querySelector('[data-entity="teacher"]');

        expect($dom->querySelector('a'))->toBeNull()
            ->and($chip->tagName)->toBe('SPAN')
            ->and(textOf($chip))->toBe('Luis Paz')
            ->and(loadLanguageClasses($chip))->toContain('rounded-full', 'text-assigned-content')->not->toContain('hover:bg-assigned');
    });

    it('LV-03: sin docente pinta el faltante; con empty en false, nada', function () {
        expect(textOf(loadLanguageDom('<x-core::teacher-link />')->querySelector('[data-missing]')))->toBe('Sin docente')
            ->and(trim((string) test()->blade('<x-core::teacher-link :empty="false" />')))->toBe('');
    });

    it('LV-02: el salón en el mapa es su clave enlazada; otro salón, texto; sin salón, el faltante; la sesión virtual, «Virtual»', function () {
        $open = loadLanguageDom('<x-core::room-link id="r-open" code="703" />')->querySelector('a[data-entity="room"]');
        $closed = loadLanguageDom('<x-core::room-link id="r-closed" code="LC-1" />');

        expect($open->getAttribute('href'))->toBe('/?lugar=s:703')
            ->and(loadLanguageClasses($open))->toContain('font-mono', 'decoration-dotted')
            ->and($closed->querySelector('a'))->toBeNull()
            ->and(textOf($closed->querySelector('[data-entity="room"]')))->toBe('LC-1')
            ->and(textOf(loadLanguageDom('<x-core::room-link />')->querySelector('[data-missing]')))->toBe('Sin salón')
            ->and(textOf(loadLanguageDom('<x-core::room-link virtual />')->querySelector('span')))->toBe('Virtual');
    });

    it('LV-02: la materia que se puede abrir enlaza al catálogo; otra es texto', function () {
        $open = loadLanguageDom('<x-core::subject-link id="s-open" name="Fundamentos de Programación" />')->querySelector('a[data-entity="subject"]');

        expect($open->getAttribute('href'))->toBe('/materias?q=AED-1285')
            ->and(textOf($open))->toBe('Fundamentos de Programación')
            ->and(loadLanguageDom('<x-core::subject-link id="s-closed" name="Redes" />')->querySelector('a'))->toBeNull();
    });
});

describe('faltante, choque y carrera', function () {
    it('LV-03: el faltante es la ficha punteada warning con el triángulo, igual para docente, salón y horario', function (string $label) {
        $chip = loadLanguageDom('<x-core::missing-chip :label="$label" data-testid="falta" />', ['label' => $label])->querySelector('[data-missing]');

        expect(textOf($chip))->toBe($label)
            ->and($chip->getAttribute('data-testid'))->toBe('falta')
            ->and(loadLanguageClasses($chip))->toContain('border-dashed', 'border-warning', 'bg-warning/10', 'text-[color-mix(in_oklab,var(--color-warning)_85%,var(--color-base-content))]')
            ->and($chip->querySelector('svg')?->getAttribute('aria-hidden'))->toBe('true');
    })->with(['Sin docente', 'Sin salón', 'Sin horario']);

    it('el choque es la ficha error con su icono y el mensaje en title', function () {
        $chip = loadLanguageDom('<x-core::conflict-chip label="Choque · HC-05" message="El salón ya está ocupado." />')->querySelector('[data-conflict]');

        expect(textOf($chip))->toBe('Choque · HC-05')
            ->and($chip->getAttribute('title'))->toBe('El salón ya está ocupado.')
            ->and(loadLanguageClasses($chip))->toContain('border-error', 'text-error')
            ->and($chip->querySelector('svg'))->not->toBeNull();
    });

    it('el aviso (Salones distintos) es la ficha punteada info del tamaño del faltante, con su icono y el mensaje en title', function () {
        $chip = loadLanguageDom('<x-core::notice-chip label="Salones distintos" message="Usan más de un salón." data-testid="aviso" />')->querySelector('[data-notice]');
        $missing = loadLanguageDom('<x-core::missing-chip label="Sin salón" />')->querySelector('[data-missing]');

        expect(textOf($chip))->toBe('Salones distintos')
            ->and($chip->getAttribute('title'))->toBe('Usan más de un salón.')
            ->and($chip->getAttribute('data-testid'))->toBe('aviso')
            ->and(loadLanguageClasses($chip))->toContain('border-dashed', 'border-info', 'bg-info/10', 'text-info', 'min-h-6', 'text-[12.5px]')
            ->and(loadLanguageClasses($missing))->toContain('min-h-6', 'text-[12.5px]')
            ->and($chip->querySelector('svg')?->getAttribute('aria-hidden'))->toBe('true');
    });

    it('la carrera es su clave en Mono con el nombre para lectores de pantalla; la de Paralelos conserva su estado', function () {
        $tag = loadLanguageDom('<x-core::career-tag code="ISIC" name="Ingeniería en Sistemas Computacionales" />')->querySelector('abbr');
        $accepted = loadLanguageDom('<x-core::career-tag code="ISIC" name="Sistemas" :accepted="true" />')->querySelector('abbr');
        $pending = loadLanguageDom('<x-core::career-tag code="ISIC" name="Sistemas" :accepted="false" />')->querySelector('abbr');

        expect($tag->getAttribute('title'))->toBe('Ingeniería en Sistemas Computacionales')
            ->and(textOf($tag))->toBe('ISIC (Ingeniería en Sistemas Computacionales)')
            ->and(loadLanguageClasses($tag))->toContain('font-mono', 'bg-neutral/15')
            ->and($accepted->getAttribute('title'))->toBe('Sistemas · parte aceptada')
            ->and(loadLanguageClasses($accepted))->toContain('text-success')
            ->and(loadLanguageClasses($pending))->toContain('bg-base-100')
            ->and(trim((string) test()->blade('<x-core::career-tag />')))->toBe('');
    });
});

describe('referencia al grupo y ficha de sesión', function () {
    it('la referencia dice materia, clave · letra, carrera, semestre y campus', function () {
        $campus = Campus::factory()->make(['code' => 'C2', 'name' => 'Campus II']);
        $ref = loadLanguageDom(
            '<x-core::group-ref subject="Fundamentos de Programación" subject-id="s-open" subject-code="AED-1285" group-code="A" career="ISIC" :semester="1" :campus="$campus" />',
            ['campus' => $campus],
        );

        expect(textOf($ref->querySelector('[data-group-key]')))->toBe('AED-1285 · grupo A')
            ->and($ref->querySelector('a[data-entity="subject"]')?->getAttribute('href'))->toBe('/materias?q=AED-1285')
            ->and(textOf($ref->querySelector('abbr')))->toBe('ISIC')
            ->and(textOf($ref->querySelector('div')))->toContain('Sem. 1')->toContain('C2');
    });

    it('LV-01: la clave de un grupo asignado va en el lila; con href es enlace y con click un botón del cajón', function () {
        $assigned = loadLanguageDom('<x-core::group-ref subject-code="AED-1285" group-code="A" assigned href="/horarios?grupo=1" />')->querySelector('a[data-group-key]');
        $button = loadLanguageDom('<x-core::group-ref subject-code="AED-1285" group-code="B" click="openGroup(1)" />')->querySelector('button[data-group-key]');

        expect(loadLanguageClasses($assigned))->toContain(AssignedSurface::KEY)
            ->and($assigned->hasAttribute('wire:navigate'))->toBeTrue()
            ->and($button->getAttribute('wire:click'))->toBe('openGroup(1)')
            ->and(loadLanguageClasses($button))->not->toContain(AssignedSurface::KEY);
    });

    it('la sesión lleva sus horas y el salón enlazado; el texto se lee «Lu–Vi 10–11 · 703»', function () {
        $chip = loadLanguageDom('<x-core::session-chip label="Lu–Vi 10–11" room-id="r-open" room="703" />');

        expect(textOf($chip->querySelector('span')))->toBe('Lu–Vi 10–11 · 703')
            ->and($chip->querySelector('a[data-entity="room"]')?->getAttribute('href'))->toBe('/?lugar=s:703')
            ->and($chip->querySelector('[data-missing]'))->toBeNull();
    });

    it('LV-03: la sesión sin salón lleva el faltante; sin salones en la modalidad, no; la virtual dice «Virtual»; el choque va al lado', function () {
        $without = loadLanguageDom('<x-core::session-chip label="Lu–Vi 11–12" />');
        $noRooms = loadLanguageDom('<x-core::session-chip label="Lu–Vi 11–12" :rooms="false" />');
        $virtual = loadLanguageDom('<x-core::session-chip label="Sa 9–13" virtual conflict="Choque de salón" conflict-title="HC-02" />');

        expect(textOf($without->querySelector('[data-missing]')))->toBe('Sin salón')
            ->and($noRooms->querySelector('[data-missing]'))->toBeNull()
            ->and(textOf($virtual->querySelector('span')))->toContain('Sa 9–13 · Virtual')
            ->and($virtual->querySelector('[data-missing]'))->toBeNull()
            ->and($virtual->querySelector('[data-conflict]')?->getAttribute('title'))->toBe('HC-02');
    });
});

describe('superficie y tema', function () {
    it('LV-01: la superficie asignada es el relleno lila con el riel de 4 px, y nada sin docente', function () {
        expect(AssignedSurface::classes())->toBe('bg-assigned shadow-[inset_4px_0_0_var(--color-assigned-border)]')
            ->and(AssignedSurface::classes(false))->toBe('');
    });

    it('LV-01: los tokens «asignado» existen en el tema claro y en el oscuro, y la selección usa el mismo lila', function () {
        $css = file_get_contents(base_path('resources/css/app.css'));
        $themes = preg_split('/@plugin \'daisyui\/theme\'/', $css);

        foreach ([1, 2] as $theme) {
            foreach (['', '-border', '-content'] as $suffix) {
                expect($themes[$theme])->toMatch("/--nexus-assigned{$suffix}: #[0-9a-f]{6};/")
                    ->toContain("--nexus-standing-seleccionada{$suffix}: var(--nexus-assigned{$suffix});");
                expect($css)->toContain("--color-assigned{$suffix}: var(--nexus-assigned{$suffix});");
            }
        }
    });

    it('LV-01: ninguna cadena de seriación es lila, en los dos temas y en los PDF publicados, que copian el tema claro', function () {
        // Tono OKLCH (grados) de un color hex; el lila de «asignado» y una cadena deben quedar a más de 20° (chain-10 era 309°, el lila 293°-295°).
        $hue = function (string $hex): float {
            $linear = array_map(function (string $pair): float {
                $value = hexdec($pair) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));
            [$r, $g, $b] = $linear;
            $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
            $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
            $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
            $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
            $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

            return fmod(rad2deg(atan2($bb, $a)) + 360, 360);
        };
        $css = file_get_contents(base_path('resources/css/app.css'));
        $themes = preg_split('/@plugin \'daisyui\/theme\'/', $css);

        foreach ([1, 2] as $theme) {
            preg_match('/--nexus-assigned-border: (#[0-9a-f]{6});/', $themes[$theme], $assigned);
            preg_match_all('/--nexus-chain-(\d+): (#[0-9a-f]{6});/', $themes[$theme], $chains);

            expect($chains[2])->toHaveCount(12);

            foreach ($chains[2] as $index => $color) {
                $distance = abs($hue($color) - $hue($assigned[1]));

                expect(min($distance, 360 - $distance))->toBeGreaterThan(20.0, "chain-{$chains[1][$index]} ({$color}) se lee como el lila de «asignado».");
            }

            if ($theme === 1) {
                expect(PublishedPdf::CHAINS)->toBe($chains[2]);
            }
        }
    });
});
