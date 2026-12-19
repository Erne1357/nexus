<?php

namespace App\Modules\Core\Mail\Dispatch;

/**
 * Un envío de correo que Nexus puede mandar, declarado por el módulo que lo dispara en `mailDispatches()` de su provider.
 * Cada envío tiene su interruptor (tabla `mail_dispatches`), apagado por omisión. Solo describe: no guarda nada del
 * usuario ni de la petición.
 */
final readonly class MailDispatch
{
    /**
     * @param  string  $key  `modulo.nombre`, en minúsculas y guiones bajos
     * @param  list<string>  $rules  ids de las reglas de negocio que lo rigen
     * @param  list<string>  $buttons  los botones que lo disparan
     */
    public function __construct(
        public string $key,
        public string $module,
        public string $area,
        public string $name,
        public MailDispatchKind $kind,
        public string $trigger,
        public string $recipients,
        public string $whenOff,
        public array $rules = [],
        public ?string $schedule = null,
        public ?string $subject = null,
        public array $buttons = [],
    ) {}
}
