<?php

namespace App\Modules\Core\Tutorials;

use App\Modules\Core\Authorization\Permission;

/**
 * Un tutorial que declara un módulo en tutorials() de su provider (diseño de tutoriales, 7 de diciembre de 2026): un
 * recorrido paso a paso sobre la pantalla real de `$route`, que con `?tutorial=<key>` carga datos de ejemplo (TU-02).
 *
 * - `$permission`: lo abre quien tiene ese permiso en algún alcance (Actor::allowsAny), el mismo que pide la pantalla;
 *   sin permiso (la presentación, sobre el Resumen que todos ven), lo abre quien actúa con uno de `$profiles`.
 * - `$script`: la ruta absoluta del JSON con sus pasos (TutorialScript).
 * - `$profiles`: los perfiles de tutorial (Role::tutorialProfile: `docente`, `alumno`) a quienes se lo ofrece el aviso
 *   del primer ingreso (TU-06); vacío, a nadie.
 * - `$primary`: si es el que el aviso propone primero («Empezar la presentación»).
 * - `$realCard`: la clase que dice lo real del usuario junto al ejemplo (la tarjeta «Tu turno real», TU-07), o null.
 *
 * @phpstan-type RealCard class-string<TutorialRealCard>
 */
final readonly class Tutorial
{
    /**
     * @param  list<string>  $profiles
     * @param  class-string<TutorialRealCard>|null  $realCard
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $summary,
        public string $route,
        public ?Permission $permission,
        public string $script,
        public array $profiles = [],
        public string $icon = 'o-question-mark-circle',
        public bool $primary = false,
        public ?string $realCard = null,
    ) {}

    /**
     * La dirección de la pantalla en modo tutorial.
     */
    public function url(): string
    {
        return route($this->route, ['tutorial' => $this->key]);
    }
}
