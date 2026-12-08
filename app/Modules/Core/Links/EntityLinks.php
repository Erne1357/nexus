<?php

namespace App\Modules\Core\Links;

use App\Modules\Core\Models\User;
use Closure;
use LogicException;

/**
 * El registro de los enlaces de entidad (LV-02): por cada tipo, la función con la que el módulo dueño de la página
 * destino dice a dónde lleva cada id **para quien mira**. Core no depende de Faculty, Facilities ni Academic: cada módulo
 * registra su función en su boot(), como las fuentes de CredentialPhotos.
 *
 * La función recibe los ids de una vez (una pantalla larga pide cientos) y el usuario, y devuelve `[id => url]` solo de
 * los que ese usuario puede abrir; los que faltan son texto plano, nunca un enlace que acaba en 403. Las funciones se
 * registran solo al arrancar y no guardan nada de una petición, así que el registro es singleton y seguro con Octane;
 * lo que cambia por petición (qué ya se resolvió, para quién) vive en EntityLinkUrls, que es `scoped`.
 */
final class EntityLinks
{
    /** @var array<string, Closure(list<string>, User): array<string, string>> */
    private array $resolvers = [];

    /**
     * @param  Closure(list<string>, User): array<string, string>  $resolver
     */
    public function register(EntityType $type, Closure $resolver): void
    {
        if (isset($this->resolvers[$type->value])) {
            throw new LogicException("El enlace de «{$type->value}» ya está registrado.");
        }

        $this->resolvers[$type->value] = $resolver;
    }

    public function has(EntityType $type): bool
    {
        return isset($this->resolvers[$type->value]);
    }

    /**
     * La URL de cada id que `$user` puede abrir. Un tipo sin función registrada no enlaza nada.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function resolve(EntityType $type, array $ids, User $user): array
    {
        $resolver = $this->resolvers[$type->value] ?? null;

        if ($resolver === null || $ids === []) {
            return [];
        }

        return array_filter($resolver($ids, $user), fn (mixed $url): bool => is_string($url) && $url !== '');
    }
}
