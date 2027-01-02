{{--
    El lugar del docente en un grupo de la oferta: «Asignado a ti» (la marca lila de lo suyo, LV-01), su lugar como cifra («14 de 139», neutra, con
    las cifras en Mono) o, si cuenta en «Entre tus 3 primeros», en success con `o-star`; sin ranking, «Sin lugar». La
    oferta lo incluye solo con el lugar a la vista (SEL-21) o, en una ficha suya, para «Asignado a ti».
--}}
@if ($group['is_mine'])
    @include('staffing::offer.assigned-mark', ['markKind' => 'mine', 'markLabel' => 'Asignado a usted'])
@elseif ($group['rank'] === null)
    <span class="badge badge-neutral badge-soft h-6.5 whitespace-nowrap font-medium" data-testid="offer-position">Sin lugar</span>
@else
    <span @class(['badge badge-soft h-6.5 gap-1 whitespace-nowrap font-medium', 'badge-success' => $group['top'], 'badge-neutral' => ! $group['top']]) data-testid="offer-position">
        @if ($group['top'])
            <x-icon name="o-star" class="h-3.5 w-3.5" aria-hidden="true" />
        @endif
        <span class="font-mono">{{ $group['rank'] }}</span> de <span class="font-mono">{{ $group['total'] }}</span>
    </span>
@endif
