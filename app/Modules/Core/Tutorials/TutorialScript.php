<?php

namespace App\Modules\Core\Tutorials;

use InvalidArgumentException;

/**
 * Los pasos de un tutorial (TU-04), leídos de su JSON y revisados: `{"title", "who", "example", "steps": [...]}`
 * (`example`, por omisión sí: si la pantalla carga datos de ejemplo; la presentación no). Cada paso:
 *
 * - `id` (único, en minúsculas y guiones), `title` y `body` (lo que se lee; `bodyPhone` lo cambia en celular);
 * - `chapter`: el capítulo al que pertenece, para la lista de pasos;
 * - `variant`: solo para ese perfil (`docente`, `alumno`); sin él, para todos;
 * - `target` y `targetPhone`: el selector del elemento que se resalta (`[data-tour=…]`); sin él, toda la pantalla;
 * - `scene`: cómo debe estar la pantalla en ese paso; lo aplica la página en modo tutorial (cada página revisa sus llaves);
 * - `shell`: lo que se abre del marco: `menu` (el menú completo), `menuAuto` (el menú solo si el elemento del paso, una
 *   entrada del menú, no se ve: en celular o con el menú plegado) o `card` (la tarjeta de la cuenta);
 * - `await`: la acción que espera (`selector` donde se toca, `label` y `labelPhone` que lo piden, `then` el selector que
 *   se resalta después); sin hacerla no hay «Siguiente», pero «Hazlo por mí» la hace;
 * - `real`: si junto al paso va lo real del usuario (TutorialRealCard);
 * - `rules`: las reglas que respalda el texto (SEL-05, TU-01…), para revisarlo; no se muestran.
 *
 * Una llave desconocida o un dato de otro tipo es un error: el JSON no se carga a medias.
 */
final class TutorialScript
{
    private const array STEP_KEYS = ['id', 'title', 'body', 'bodyPhone', 'chapter', 'variant', 'target', 'targetPhone', 'scene', 'shell', 'await', 'real', 'rules'];

    private const array AWAIT_KEYS = ['selector', 'label', 'labelPhone', 'then'];

    private const array SHELL_KEYS = ['menu', 'menuAuto', 'card'];

    /**
     * @param  array{title: string, who: string, example?: bool, steps: list<array<string, mixed>>}  $data
     */
    private function __construct(private array $data) {}

    public static function load(string $path): self
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("No existe el guion del tutorial {$path}.");
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (! is_array($data)) {
            throw new InvalidArgumentException("El guion {$path} no es JSON válido.");
        }

        $errors = self::errors($data);

        if ($errors !== []) {
            throw new InvalidArgumentException('El guion '.basename($path).' tiene errores: '.implode(' ', $errors));
        }

        return new self($data);
    }

    /**
     * Lo que está mal en un guion; vacío si está bien.
     *
     * @param  array<mixed>  $data
     * @return list<string>
     */
    public static function errors(array $data): array
    {
        $errors = [];

        foreach (['title', 'who'] as $key) {
            if (! self::text($data[$key] ?? null)) {
                $errors[] = "Falta «{$key}».";
            }
        }

        if (array_diff(array_keys($data), ['title', 'who', 'example', 'steps']) !== []) {
            $errors[] = 'Llaves desconocidas: '.implode(', ', array_diff(array_keys($data), ['title', 'who', 'example', 'steps'])).'.';
        }

        if (array_key_exists('example', $data) && ! is_bool($data['example'])) {
            $errors[] = '«example» debe ser sí o no.';
        }

        if (! is_array($data['steps'] ?? null) || $data['steps'] === [] || ! array_is_list($data['steps'])) {
            return [...$errors, 'Faltan los pasos.'];
        }

        $ids = [];

        foreach ($data['steps'] as $index => $step) {
            $at = 'Paso '.($index + 1);

            if (! is_array($step)) {
                $errors[] = "{$at}: no es un objeto.";

                continue;
            }

            foreach (array_diff(array_keys($step), self::STEP_KEYS) as $unknown) {
                $errors[] = "{$at}: llave desconocida «{$unknown}».";
            }

            if (! is_string($step['id'] ?? null) || preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $step['id']) !== 1) {
                $errors[] = "{$at}: «id» en minúsculas y guiones.";
            } elseif (isset($ids[$step['id']])) {
                $errors[] = "{$at}: «id» repetido ({$step['id']}).";
            } else {
                $ids[$step['id']] = true;
            }

            foreach (['title', 'body'] as $key) {
                if (! self::text($step[$key] ?? null)) {
                    $errors[] = "{$at}: falta «{$key}».";
                }
            }

            foreach (['bodyPhone', 'chapter', 'variant', 'target', 'targetPhone'] as $key) {
                if (array_key_exists($key, $step) && ! self::text($step[$key])) {
                    $errors[] = "{$at}: «{$key}» debe ser texto.";
                }
            }

            if (array_key_exists('scene', $step) && (! is_array($step['scene']) || ($step['scene'] !== [] && array_is_list($step['scene'])))) {
                $errors[] = "{$at}: «scene» debe ser un objeto.";
            }

            if (array_key_exists('real', $step) && ! is_bool($step['real'])) {
                $errors[] = "{$at}: «real» debe ser sí o no.";
            }

            if (array_key_exists('shell', $step)) {
                if (! is_array($step['shell']) || array_diff(array_keys($step['shell']), self::SHELL_KEYS) !== [] || array_filter($step['shell'], fn (mixed $value): bool => ! is_bool($value)) !== []) {
                    $errors[] = "{$at}: «shell» solo lleva «menu», «menuAuto» y «card», sí o no.";
                }
            }

            if (array_key_exists('await', $step)) {
                $await = $step['await'];

                if (! is_array($await) || ! self::text($await['selector'] ?? null) || ! self::text($await['label'] ?? null) || array_diff(array_keys($await), self::AWAIT_KEYS) !== []) {
                    $errors[] = "{$at}: «await» lleva «selector» y «label» (y, si acaso, «labelPhone» y «then»).";
                } elseif ((array_key_exists('then', $await) && ! self::text($await['then'])) || (array_key_exists('labelPhone', $await) && ! self::text($await['labelPhone']))) {
                    $errors[] = "{$at}: «then» y «labelPhone» deben ser texto.";
                }
            }

            $rules = $step['rules'] ?? null;

            if (! is_array($rules) || $rules === [] || ! array_is_list($rules) || array_filter($rules, fn (mixed $rule): bool => ! is_string($rule) || preg_match('/^[A-Z]{2,3}-(S)?\d{1,3}$/', $rule) !== 1) !== []) {
                $errors[] = "{$at}: «rules» lista las reglas que lo respaldan (SEL-05, TU-01…).";
            }
        }

        return $errors;
    }

    public function title(): string
    {
        return $this->data['title'];
    }

    /**
     * Si la pantalla del tutorial carga datos de ejemplo (la franja lo dice).
     */
    public function example(): bool
    {
        return $this->data['example'] ?? true;
    }

    /**
     * Quién se ve en el ejemplo («ves la Oferta de la Mtra. Ejemplo»), para la franja del modo tutorial.
     */
    public function who(): string
    {
        return $this->data['who'];
    }

    /**
     * Los pasos para un perfil (`docente`, `alumno` o null): los comunes y los de su variante, sin `rules`.
     *
     * @return list<array<string, mixed>>
     */
    public function steps(?string $variant = null): array
    {
        $steps = array_filter($this->data['steps'], fn (array $step): bool => ! isset($step['variant']) || $step['variant'] === $variant);

        return array_values(array_map(function (array $step): array {
            unset($step['rules']);

            return $step;
        }, $steps));
    }

    /**
     * Todos los pasos tal cual, con sus reglas (para revisar el guion).
     *
     * @return list<array<string, mixed>>
     */
    public function rawSteps(): array
    {
        return $this->data['steps'];
    }

    private static function text(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
