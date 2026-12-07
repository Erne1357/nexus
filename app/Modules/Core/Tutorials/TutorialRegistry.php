<?php

namespace App\Modules\Core\Tutorials;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\ModuleServiceProvider;
use LogicException;

/**
 * Registro de los tutoriales (TU-01): los que cada módulo declara en tutorials() de su provider, en el orden de
 * bootstrap/providers.php. Core lo arma una vez y lo comparte entre peticiones (Octane): es inmutable, y lo que depende
 * del usuario (quién abre cuál) se calcula con el Actor de cada llamada, sin guardarlo.
 */
final readonly class TutorialRegistry
{
    /**
     * La llave que guarda el aviso del primer ingreso en el avance (TU-06); ningún tutorial se llama así.
     */
    public const string INVITATION = 'invitacion';

    /**
     * @param  array<string, Tutorial>  $tutorials
     */
    private function __construct(private array $tutorials) {}

    /**
     * @param  iterable<ModuleServiceProvider>  $modules
     */
    public static function fromModules(iterable $modules): self
    {
        $tutorials = [];

        foreach ($modules as $module) {
            foreach ($module->tutorials() as $tutorial) {
                $tutorials[] = $tutorial;
            }
        }

        return self::of($tutorials);
    }

    /**
     * @param  list<Tutorial>  $tutorials
     */
    public static function of(array $tutorials): self
    {
        $keyed = [];

        foreach ($tutorials as $tutorial) {
            if (preg_match('/^[a-z][a-z0-9-]{1,38}$/', $tutorial->key) !== 1 || $tutorial->key === self::INVITATION) {
                throw new LogicException("La llave de tutorial «{$tutorial->key}» no es válida.");
            }

            if (isset($keyed[$tutorial->key])) {
                throw new LogicException("El tutorial «{$tutorial->key}» está declarado dos veces.");
            }

            $keyed[$tutorial->key] = $tutorial;
        }

        return new self($keyed);
    }

    /**
     * @return list<Tutorial>
     */
    public function all(): array
    {
        return array_values($this->tutorials);
    }

    public function find(string $key): ?Tutorial
    {
        return $this->tutorials[$key] ?? null;
    }

    /**
     * El tutorial `$key` si el usuario lo puede abrir (TU-03: tiene el permiso de su pantalla) y, si se da `$route`, si
     * es el de esa pantalla; si no, null.
     */
    public function opens(Actor $actor, string $key, ?string $route = null): ?Tutorial
    {
        $tutorial = $this->find($key);

        if ($tutorial === null || ($route !== null && $tutorial->route !== $route)) {
            return null;
        }

        return $actor->user() !== null && self::allowed($actor, $tutorial) ? $tutorial : null;
    }

    /**
     * Los que el aviso del primer ingreso ofrece al puesto activo del usuario (TU-06), el principal primero; vacío si su
     * puesto no tiene ninguno.
     *
     * @return list<Tutorial>
     */
    public function invitationFor(Actor $actor): array
    {
        $profile = $actor->activeRole()?->tutorialProfile();

        if ($profile === null) {
            return [];
        }

        $offered = array_values(array_filter(
            $this->tutorials,
            fn (Tutorial $tutorial): bool => in_array($profile, $tutorial->profiles, true) && self::allowed($actor, $tutorial),
        ));
        usort($offered, fn (Tutorial $a, Tutorial $b): int => $b->primary <=> $a->primary);

        return $offered;
    }

    /**
     * TU-03: con permiso, quien lo tiene en algún alcance; sin permiso, quien actúa con uno de sus perfiles.
     */
    private static function allowed(Actor $actor, Tutorial $tutorial): bool
    {
        return $tutorial->permission === null
            ? in_array($actor->activeRole()?->tutorialProfile(), $tutorial->profiles, true)
            : $actor->allowsAny($tutorial->permission);
    }
}
