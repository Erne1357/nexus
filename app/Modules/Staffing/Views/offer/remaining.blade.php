{{--
    Las horas que le quedan al docente y las que le quedarían con este grupo (panel de la oferta). Una cifra negativa nunca
    se escribe «-2 h»: si el grupo lo pasa de su carga se dice cuánto se pasa, «2 h de más».
--}}@php($after = $b['remaining_after_hours'])Te quedan <b class="font-mono">{{ $b['remaining_hours'] }} h</b>@if ($after === null).@elseif ($after < 0) y con este grupo tendrías <b class="font-mono" data-testid="offer-excess">{{ abs($after) }} h de más</b>.@else y con este grupo te quedarían <b class="font-mono">{{ $after }} h</b>.@endif