<?php

namespace App\Modules\Core\Enums;

/**
 * Hasta dónde llegó un usuario en un tutorial (TU-05): lo empezó, lo terminó o lo dejó para después. «Terminado» no se
 * pierde: si lo vuelve a recorrer, sigue terminado. «Dejado para después» es lo que guarda «Ahora no» del aviso del
 * primer ingreso (la llave `invitacion`).
 */
enum TutorialStatus: string
{
    case Started = 'started';
    case Completed = 'completed';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Started => 'Empezado',
            self::Completed => 'Terminado',
            self::Dismissed => 'Dejado para después',
        };
    }
}
