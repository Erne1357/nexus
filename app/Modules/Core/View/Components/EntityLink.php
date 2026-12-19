<?php

namespace App\Modules\Core\View\Components;

use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * `<x-core::entity-link>`, la base de los enlaces de la carga (LV-02; DESIGN.md, «Lenguaje de la carga»): con destino es
 * un `<a wire:navigate>`, sin destino un `<span>` con el mismo estilo y sin el subrayado (nunca un enlace que acaba en
 * 403). El destino sale de `url` si la pantalla ya lo trae, o de EntityLinkUrls con `type` e `id`: la memoria de la
 * petición pregunta a la función que registró el módulo dueño (sin consultas en Blade y sin que Core dependa de él).
 * `:link="false"` lo deja en texto aunque haya permiso. El componente nunca agrega un nombre: pinta `label`, y la pantalla
 * que oculta quién tiene un grupo (SEL-05) simplemente no lo pasa.
 *
 * Variantes: `underline` (salón y materia: negritas con subrayado punteado; al pasar el cursor, continuo) y `chip`
 * (docente: ficha redonda con filete lila e icono de persona).
 */
final class EntityLink extends Component
{
    public const array VARIANTS = ['underline', 'chip'];

    /** A dónde lleva, o null si es texto. */
    public readonly ?string $href;

    public function __construct(
        EntityLinkUrls $urls,
        public string $label,
        public ?string $type = null,
        public ?string $id = null,
        ?string $url = null,
        public bool $link = true,
        public string $variant = 'underline',
        public bool $mono = false,
        public ?string $icon = null,
    ) {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException("La variante «{$variant}» no existe; usa underline o chip.");
        }

        $entity = $type === null ? null : EntityType::from($type);

        $this->href = match (true) {
            ! $link => null,
            $url !== null && $url !== '' => $url,
            $entity !== null => $urls->url($entity, $id),
            default => null,
        };
    }

    public function render(): View
    {
        return view('core::links.entity-link');
    }
}
