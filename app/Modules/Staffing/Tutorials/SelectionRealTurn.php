<?php

namespace App\Modules\Staffing\Tutorials;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tutorials\TutorialRealCard;
use App\Modules\Staffing\Queries\MyTurnQuery;

/**
 * «Tu turno real · no es ejemplo» en el tutorial de la elección y en el aviso del primer ingreso (TU-07; maqueta «turno
 * real», tarjeta en la guía): el día, la hora y la duración de su turno, quién elige antes y su lugar, con la liga a su
 * Oferta. Sin turno en una orden publicada, la línea «Cuando se publique la orden, aquí verás tu turno» (confirmado el 7
 * de diciembre de 2026).
 */
final class SelectionRealTurn implements TutorialRealCard
{
    public function __construct(private MyTurnQuery $turns) {}

    public function for(User $user): ?array
    {
        $turn = $this->turns->forUser($user);

        if ($turn === null) {
            return null;
        }

        $time = $turn['starts']->format('G:i').($turn['ends'] === null ? '' : '–'.$turn['ends']->format('G:i'));
        $detail = array_filter([
            $turn['before'] === null ? null : "Antes que tú: {$turn['before']['name']}, a las {$turn['before']['at']->format('G:i')}",
            $turn['position'] === null ? null : "lugar {$turn['position']} de {$turn['total']}",
        ]);

        return [
            'label' => 'Tu turno real · no es ejemplo',
            'value' => $turn['starts']->isoFormat('dddd D [de] MMMM').' · '.$time.' · '.$turn['minutes'].' min',
            'detail' => $detail === [] ? null : implode(' · ', $detail).' ·',
            'url' => route('staffing.offer'),
            'link' => 'Ver mi Oferta',
        ];
    }

    public function pendingText(): string
    {
        return 'Cuando se publique la orden, aquí verás tu turno.';
    }
}
