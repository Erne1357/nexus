<?php

use Symfony\Component\Finder\Finder;

/*
| Voz de usted (ADR-0046, tarea 1.243). Todo texto que Nexus muestra a una persona (pantallas, avisos, correos, PDF,
| exportes y mensajes de error) le habla de usted: «Su grupo», «Puede…», «Elija…». Nunca de tú.
|
| La prueba busca las marcas inequívocas del tú en los textos:
| - pronombres y posesivos: tu, tus, te, ti, contigo, tuyo;
| - verbos en segunda persona que no se confunden con otra forma: tienes, puedes, quieres, podrás, revisaste…;
| - imperativos de tú al empezar una oración: «Elige…», «Pulsa…», «Revisa…».
| No puede ver un imperativo a media oración («y pulsa Guardar») ni distinguirlo de la tercera persona («el jefe
| revisa»): eso lo cuida la revisión. Lo que la prueba marca y sí es correcto (una cita textual de un documento oficial)
| va en USTED_VOICE_ALLOWED con su motivo.
|
| Se revisan las cadenas de los archivos PHP de los módulos y de lang/ y las de resources/js (solo literales, no
| comentarios ni código) y el texto de las vistas Blade (sin comentarios ni atributos de clase). Quedan fuera las migraciones, las factories, los
| comandos de consola (los lee quien opera el servidor) y las pruebas.
*/

/** Palabras del tú que no tienen otra lectura. */
const USTED_VOICE_WORDS = [
    'tu', 'tú', 'tus', 'te', 'ti', 'contigo', 'tuyo', 'tuya', 'tuyos', 'tuyas',
    'tienes', 'puedes', 'quieres', 'debes', 'necesitas', 'sabes', 'estás', 'eres', 'vas', 'haces',
    'puedas', 'tengas', 'quieras', 'debas', 'hayas', 'seas', 'estés',
    'podrías', 'deberías', 'tendrías', 'querrías',
    'hiciste', 'pediste', 'elegiste', 'escribiste', 'recibiste', 'subiste', 'abriste', 'pusiste', 'quisiste',
    'tuviste', 'dijiste', 'fuiste', 'estuviste', 'pudiste', 'viste', 'perdiste', 'cumpliste', 'escogiste',
    'asegúrate', 'comunícate', 'fíjate', 'inscríbete', 'regístrate', 'acércate', 'olvídate',
];

/**
 * Terminaciones del tú: pretérito (-aste), futuro (-rás) y condicional (-arías, -irías, -drías). Con las palabras que
 * terminan igual y no son verbos.
 */
const USTED_VOICE_ENDINGS = '/\b\p{L}+(aste|rás|arías|irías|drías)\b/iu';

const USTED_VOICE_ENDING_NOUNS = ['contraste', 'desgaste', 'engaste', 'traste', 'atrás', 'detrás', 'secretarías', 'notarías'];

/**
 * Imperativos de tú que la prueba busca al empezar una oración: solo los que casi nunca abren una oración en tercera
 * persona. «Aplica a…», «Sigue publicado…», «Usa salones» o «Deja de verse…» describen algo y son correctos, así que
 * verbos como esos no están; tampoco los que también son sustantivo o adjetivo («Captura», «Consulta», «Descarga»,
 * «Activa», «Completa»). Esos imperativos los cuida la revisión.
 */
const USTED_VOICE_IMPERATIVES = [
    'Elige', 'Escoge', 'Pulsa', 'Presiona', 'Escribe', 'Revisa', 'Agrega', 'Añade', 'Busca', 'Selecciona', 'Intenta',
    'Ingresa', 'Recuerda', 'Mira', 'Haz', 'Pon', 'Llena', 'Corrige', 'Regresa', 'Arrastra', 'Suelta', 'Anota',
    'Escríbenos', 'Contáctanos', 'Dinos', 'Cuéntanos', 'Procura', 'Evita', 'Considera', 'Toca', 'Justifica',
    'Elígela', 'Elígelo', 'Agrégalo', 'Agrégala', 'Agrégale', 'Pídele', 'Pídelo', 'Escríbele', 'Revísalo', 'Revísala',
    'Ábrelo', 'Ábrela', 'Cámbialo', 'Cámbiala', 'Quítalo', 'Quítala', 'Dale', 'Hazlo', 'Ponlo', 'Úsalo', 'Búscalo',
    'Vuélvelo', 'Confírmalo', 'Guárdalo', 'Súbelo', 'Descárgalo', 'Bórralo', 'Muévelo', 'Suéltalo', 'Pruébalo',
];

/**
 * Textos que la prueba marca y son correctos, por archivo y fragmento exacto, con su motivo.
 *
 * @var array<string, array<string, string>>
 */
const USTED_VOICE_ALLOWED = [
    'app/Modules/AcademicLoad/AcademicLoadServiceProvider.php' => [
        'Revisa una subida de grupos y horarios' => 'Tercera persona: describe lo que hace el procedimiento.',
    ],
    'app/Modules/AcademicLoad/Notifications/LoadRepublished.php' => [
        'Cambiaron tus grupos en la carga de' => 'Título anterior a ADR-0046: reconoce los avisos que ya se enviaron; no se muestra.',
    ],
    'app/Modules/Scheduling/Rules/ReanalysisAdvisor.php' => [
        'Toca a ' => 'Tercera persona: el cambio toca (afecta) a esas carreras.',
    ],
    'app/Modules/CatalogValidation/Views/review/record-name.blade.php' => [
        '<span>Suelta</span>' => 'Adjetivo: una materia suelta, sin plan.',
    ],
    'app/Modules/Faculty/FacultyServiceProvider.php' => [
        'Elige en su turno' => 'Tercera persona: el docente elige en su turno.',
    ],
    'app/Modules/Faculty/Livewire/pages/teacher/teacher.php' => [
        'Elige en su turno' => 'Tercera persona: el docente elige en su turno.',
    ],
    'app/Modules/Staffing/Actions/Selection/PublishSelection.php' => [
        'Elige en su turno' => 'Cita de la etiqueta de la ficha: el docente elige en su turno.',
    ],
    'app/Modules/Staffing/Actions/Selection/SetFixedSelectionOrder.php' => [
        'Elige en su turno' => 'Cita de la etiqueta de la ficha: el docente elige en su turno.',
    ],
    'app/Modules/Imports/ImportsServiceProvider.php' => [
        'Revisa una subida de alumnos' => 'Tercera persona: describe lo que hace el procedimiento.',
    ],
];

/**
 * Los textos de un archivo PHP: sus literales de cadena, sin comentarios ni código.
 *
 * @return list<array{line: int, text: string}>
 */
function ustedVoicePhpStrings(string $source): array
{
    $strings = [];

    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
            $strings[] = ['line' => $token[2], 'text' => $token[1]];
        }
    }

    return $strings;
}

/**
 * El texto de una vista Blade por renglón: sin comentarios de Blade ni de HTML y sin el valor de `class`.
 *
 * @return list<array{line: int, text: string}>
 */
function ustedVoiceBladeLines(string $source): array
{
    $keepLines = fn (array $match): string => str_repeat("\n", substr_count($match[0], "\n"));
    $source = (string) preg_replace_callback('/\{\{--.*?--\}\}|<!--.*?-->/s', $keepLines, $source);
    $source = (string) preg_replace('/\b(class|:class|x-bind:class)\s*=\s*"[^"]*"/', '', $source);

    $lines = [];

    foreach (explode("\n", $source) as $index => $text) {
        $lines[] = ['line' => $index + 1, 'text' => $text];
    }

    return $lines;
}

/**
 * Los textos de un archivo JavaScript: sus literales de cadena y de plantilla, sin los comentarios. Un tramo que trae
 * código (`=>`, `const`, `return`…) es un emparejamiento de comillas que cruzó código, no un texto, y se salta.
 *
 * @return list<array{line: int, text: string}>
 */
function ustedVoiceJsStrings(string $source): array
{
    $keepLines = fn (array $match): string => str_repeat("\n", substr_count($match[0], "\n"));
    $source = (string) preg_replace_callback('~/\*.*?\*/|(?<![:\'"`\\\\])//[^\n]*~s', $keepLines, $source);
    $strings = [];

    preg_match_all('/([\'"`])((?:\\\\.|(?!\1).)*)\1/s', $source, $found, PREG_OFFSET_CAPTURE);

    foreach ($found[2] as [$text, $offset]) {
        if (preg_match('/=>|\b(const|let|return|function)\b/', $text) === 1) {
            continue;
        }

        $strings[] = ['line' => substr_count(substr($source, 0, $offset), "\n") + 1, 'text' => $text];
    }

    return $strings;
}

/**
 * Las marcas del tú en un texto.
 *
 * @return list<string>
 */
function ustedVoiceMarks(string $text): array
{
    $marks = [];
    $words = implode('|', array_map(fn (string $word): string => preg_quote($word, '/'), USTED_VOICE_WORDS));

    if (preg_match_all('/(?<![\p{L}\d_\-\/.$@])('.$words.')(?![\p{L}\d_\-\/])/iu', $text, $found)) {
        $marks = [...$marks, ...array_filter($found[1], fn (string $word): bool => mb_strlen($word) > 2 || $word !== mb_strtoupper($word))];
    }

    if (preg_match_all(USTED_VOICE_ENDINGS, $text, $found)) {
        $marks = [...$marks, ...array_filter($found[0], fn (string $word): bool => ! in_array(mb_strtolower($word), USTED_VOICE_ENDING_NOUNS, true))];
    }

    $imperatives = implode('|', USTED_VOICE_IMPERATIVES);

    if (preg_match_all('/(?:^\s*|[.!?¿¡:;>«"\'(]\s*|\\\\n\s*)('.$imperatives.')(?![\p{L}])/u', $text, $found)) {
        $marks = [...$marks, ...$found[1]];
    }

    return array_values($marks);
}

/**
 * Cada texto con tú de la interfaz: «ruta:renglón: marcas | texto».
 *
 * @return list<string>
 */
function ustedVoiceOffenders(): array
{
    $root = dirname(__DIR__, 2);
    $finder = Finder::create()->files()->in(["{$root}/app", "{$root}/lang", "{$root}/resources/views", "{$root}/resources/js"])
        ->name(['*.php', '*.js'])->notPath(['#/Database/Migrations/#', '#/Database/Factories/#', '#/Console/#']);

    $offenders = [];

    foreach ($finder as $file) {
        $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
        $source = $file->getContents();
        $texts = match (true) {
            str_ends_with($path, '.blade.php') => ustedVoiceBladeLines($source),
            str_ends_with($path, '.js') => ustedVoiceJsStrings($source),
            default => ustedVoicePhpStrings($source),
        };
        $allowed = USTED_VOICE_ALLOWED[$path] ?? [];

        foreach ($texts as ['line' => $line, 'text' => $text]) {
            $marks = ustedVoiceMarks($text);

            if ($marks === [] || array_any(array_keys($allowed), fn (string $fragment): bool => str_contains($text, $fragment))) {
                continue;
            }

            $offenders[] = "{$path}:{$line}: ".implode(', ', array_unique($marks)).' | '.trim((string) preg_replace('/\s+/', ' ', $text));
        }
    }

    sort($offenders);

    return $offenders;
}

it('speaks to people in «usted», never in «tú» (ADR-0046)', function () {
    expect(ustedVoiceOffenders())->toBe([]);
});

it('keeps only allowed fragments that still appear in their files', function () {
    $root = dirname(__DIR__, 2);
    $stale = [];

    foreach (USTED_VOICE_ALLOWED as $path => $fragments) {
        $source = is_file("{$root}/{$path}") ? (string) file_get_contents("{$root}/{$path}") : '';

        foreach (array_keys($fragments) as $fragment) {
            if (! str_contains($source, $fragment)) {
                $stale[] = "{$path}: {$fragment}";
            }
        }
    }

    expect($stale)->toBe([]);
});

it('finds the marks of «tú» and lets «usted» through', function (string $text, bool $flagged) {
    expect(ustedVoiceMarks($text) !== [])->toBe($flagged);
})->with([
    'posesivo' => ['Tu equipo y avisos', true],
    'pronombre' => ['Lo que te toca hoy', true],
    'verbo' => ['Tienes catálogos por validar', true],
    'pretérito' => ['Revisaste los 36 docentes.', true],
    'futuro' => ['Aquí podrás ver tu carga', true],
    'condicional' => ['Con este grupo llevarías 20 h', true],
    'imperativo al inicio' => ['Elige el motivo de la baja.', true],
    'imperativo tras punto' => ['Se guardó. Pulsa Continuar.', true],
    'imperativo en renglón con sangría' => ['            Elige el archivo del SII', true],
    'tú con acento' => ['Coordinan: Ana (tú)', true],
    'usted' => ['Su equipo y avisos. Elija el motivo y pulse Guardar.', false],
    'tercera persona' => ['El jefe revisa cada registro.', false],
    'sustantivo' => ['Captura de la carga · Consulta pública · Contraste alto', false],
    'tercera persona al inicio' => ['Aplica a los planes 2009-2010. Sigue publicado. Usa salones.', false],
    'clave' => ['route("staffing.tu-carga") y data-te="1"', false],
    'atrás' => ['Volver atrás', false],
    'sustantivo en -arías' => ['Las secretarías y las ingenierías', false],
    'clave en mayúsculas' => ['Salón TI-01 y área TE', false],
]);
