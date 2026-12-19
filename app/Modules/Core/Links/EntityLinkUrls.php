<?php

namespace App\Modules\Core\Links;

use App\Modules\Core\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * La memoria de los enlaces de entidad de la petición en curso (LV-02): cada (tipo, id, usuario) se resuelve una sola
 * vez. `scoped`, nunca singleton: guarda lo que puede abrir quien mira, y con Octane eso no debe pasar a la petición de
 * otro usuario.
 *
 * Una Query o la clase del componente Livewire que arma una lista llama a prime() con todos los ids de la pantalla, y la
 * función del módulo los revisa de una vez (sin una consulta por renglón). Los componentes `x-core::*-link` piden
 * después url(); un id que nadie preparó se resuelve solo, uno por uno, y se cuenta en unprimed(): en una lista eso es una
 * consulta por renglón, así que la prueba de cada pantalla migrada pide que sea cero.
 */
final class EntityLinkUrls
{
    /** @var array<string, ?string> */
    private array $resolved = [];

    /** Cuántos ids resolvió url() sin que prime() los preparara. */
    private int $unprimed = 0;

    public function __construct(private readonly EntityLinks $links, private readonly AuthFactory $auth) {}

    /**
     * Resuelve de una vez los ids que aún no tiene en memoria.
     *
     * @param  iterable<mixed>  $ids
     */
    public function prime(EntityType $type, iterable $ids): void
    {
        $user = $this->user();

        if ($user === null) {
            return;
        }

        $pending = [];

        foreach ($ids as $id) {
            if (! is_string($id) || $id === '' || array_key_exists($this->key($type, $id, $user), $this->resolved)) {
                continue;
            }

            $pending[$id] = true;
        }

        if ($pending === []) {
            return;
        }

        $ids = array_map('strval', array_keys($pending));
        $urls = $this->links->resolve($type, $ids, $user);

        foreach ($ids as $id) {
            $this->resolved[$this->key($type, $id, $user)] = $urls[$id] ?? null;
        }
    }

    /**
     * A dónde lleva el id para quien mira, o null si no tiene enlace (sin sesión, sin permiso o sin destino).
     */
    public function url(EntityType $type, ?string $id): ?string
    {
        $user = $this->user();

        if ($id === null || $id === '' || $user === null) {
            return null;
        }

        $key = $this->key($type, $id, $user);

        if (! array_key_exists($key, $this->resolved)) {
            $this->unprimed++;
            $this->prime($type, [$id]);
        }

        return $this->resolved[$key] ?? null;
    }

    /**
     * Cuántos ids resolvió url() uno por uno en esta petición porque nadie llamó prime() con ellos. Una pantalla con
     * lista debe dejarlo en cero (su prueba lo revisa).
     */
    public function unprimed(): int
    {
        return $this->unprimed;
    }

    private function user(): ?User
    {
        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user : null;
    }

    private function key(EntityType $type, string $id, User $user): string
    {
        return $type->value.'|'.$user->getKey().'|'.$id;
    }
}
