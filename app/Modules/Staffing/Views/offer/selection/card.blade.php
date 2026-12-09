{{--
    La ficha de un grupo en su renglón de hora (maqueta A, «gc»; legibilidad revisada el 5 de diciembre de 2026): clave ·
    grupo y el espacio con su cupo en un solo dato («Sala para 30»); la materia en negritas en dos renglones; de quién es
    sin nombrar a nadie (SEL-05) con el salón (o el faltante «Sin salón», LV-03); y los días como marcas L M Mi J V.
    El docente de la cola (excepción de LV-01, señalética del 8 de diciembre de 2026) distingue cuatro estados por
    claridad, borde e icono, no solo por el tono: «Tu grupo», lila fuerte con filete de 2 px y riel de 6 px; «De otro
    docente» (o «Elección previa», SEL-16), azul `info/45` con el candado; «Se empalma con tu …», rayado gris con filete
    punteado; «Libre», gris liso. La jefatura (sin renglón en la cola, nunca ve «suyo» ni «se empalma») sigue con LV-01:
    todo grupo con docente en lila con «Asignado». Toda la ficha es un botón, así que el salón va como texto con el
    estilo del enlace (`:link="false"`): el enlace al mapa va en el drawer. «Fuera de tu experiencia académica» va al
    pie, bajo un filete; para quien asigna, «Asignar a…». Toda la ficha abre el drawer del grupo.
    Espera $card, $days (los del horario) y $inQueue (si quien ve está en la cola).
--}}
@use('App\Modules\Core\Support\AssignedSurface')
@use('App\Modules\Scheduling\Validation\Minutes')
@php
    $spaces = [
        'aula' => ['icon' => 'o-book-open', 'short' => 'Aula', 'label' => 'Aula'],
        'sala_computo' => ['icon' => 'o-computer-desktop', 'short' => 'Sala', 'label' => 'Sala de cómputo'],
        'laboratorio' => ['icon' => 'o-beaker', 'short' => 'Lab.', 'label' => 'Laboratorio'],
    ];
    $space = $spaces[$card['required_space']] ?? $spaces['aula'];
    $state = match (true) {
        $card['mine'] => 'mine',
        $card['taken'] => 'taken',
        $card['clashes'] => 'clash',
        default => 'free',
    };
    $letters = [1 => 'L', 2 => 'M', 3 => 'Mi', 4 => 'J', 5 => 'V', 6 => 'S'];
    // La tinta del estado: el texto secundario (hora, «para»), la marca de un día con sesión y la de uno sin ella.
    $ink = $inQueue ? [
        'mine' => ['sub' => 'text-assigned-content', 'on' => 'bg-assigned-content text-assigned', 'off' => 'border-current text-assigned-content'],
        'taken' => ['sub' => 'text-base-content', 'on' => 'bg-base-content text-base-100', 'off' => 'border-current text-base-content'],
        'clash' => ['sub' => 'text-secondary-muted', 'on' => 'bg-secondary-muted text-base-100', 'off' => 'border-current text-secondary-muted'],
        'free' => ['sub' => 'text-neutral', 'on' => 'bg-neutral text-neutral-content', 'off' => 'border-current text-neutral'],
    ][$state] : ['sub' => 'text-neutral', 'on' => 'bg-neutral text-neutral-content', 'off' => 'border-neutral/60 text-neutral'];
@endphp
<button type="button" wire:key="card-{{ $card['starts_at'] }}-{{ $card['group_id'] }}" data-testid="selection-card-{{ $card['group_id'] }}"
    wire:click="$dispatchTo('staffing::components.selection-group-drawer', 'open-selection-group', { id: '{{ $card['group_id'] }}' })"
    @if ($inQueue) data-state="{{ $state }}" @endif
    @class([
        'grid min-w-0 content-start gap-1.5 rounded-field py-2.5 pe-3 text-start focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary ps-3',
        'border border-base-content/50 bg-base-100 hover:bg-base-200' => ! $inQueue && ! $card['taken'],
        'border bg-assigned '.AssignedSurface::BORDER.' text-assigned-content hover:border-assigned-border' => ! $inQueue && $card['taken'],
        'border-2 border-s-8 border-assigned-border bg-assigned-border/30 text-assigned-content hover:border-assigned-content' => $inQueue && $state === 'mine',
        'border border-info bg-info/45 text-base-content hover:border-base-content' => $inQueue && $state === 'taken',
        'border border-dashed border-base-content/55 bg-[image:repeating-linear-gradient(135deg,var(--color-base-200)_0_10px,color-mix(in_srgb,var(--color-base-content)_15%,var(--color-base-200))_10px_20px)] text-secondary-muted hover:border-base-content' => $inQueue && $state === 'clash',
        'border border-base-content/55 bg-base-200 hover:border-base-content' => $inQueue && $state === 'free',
    ])>
    <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
        <b class="font-mono text-[13.5px] font-semibold whitespace-nowrap">{{ $card['subject_code'] }}<span class="mx-1 {{ $ink['sub'] }}" aria-hidden="true">·</span>{{ $card['group_code'] }}</b>
        @if ($card['time'])
            <span class="font-mono text-[12.5px] whitespace-nowrap {{ $ink['sub'] }}">{{ $card['time'] }}</span>
        @endif
        <span class="ms-auto inline-flex flex-none items-center gap-1 text-[12.5px] font-medium whitespace-nowrap" title="{{ $space['label'] }} para {{ $card['capacity'] }} lugares">
            <x-icon :name="$space['icon']" class="h-4 w-4" aria-hidden="true" /><span aria-hidden="true">{{ $space['short'] }}</span><span class="sr-only">{{ $space['label'] }}</span>
            <span class="{{ $ink['sub'] }}">para</span>
            <span class="font-mono font-semibold">{{ $card['capacity'] }}</span><span class="sr-only"> lugares</span>
        </span>
    </span>
    <span class="line-clamp-2 min-h-[2.6em] text-[15px] font-bold leading-snug" title="{{ $card['subject_name'] }}">{{ $card['subject_name'] }}</span>
    <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-[13px]">
        @if ($state === 'mine')
            @include('staffing::offer.assigned-mark', ['markKind' => 'mine', 'markLabel' => 'Tu grupo'])
            @if ($card['prior'] ?? false)
                @include('staffing::offer.assigned-mark', ['markKind' => 'prior'])
            @endif
        @elseif ($card['taken'])
            @include('staffing::offer.assigned-mark', ['markKind' => ($card['prior'] ?? false) ? 'prior' : 'taken', 'markTestid' => 'selection-taken'] + ($inQueue ? ['markTone' => 'info', 'markLabel' => ($card['prior'] ?? false) ? null : 'De otro docente'] : []))
        @elseif ($state === 'clash')
            {{-- Sobre el rayado, la ficha del choque va sobre blanco (su `error/10` solo, sobre la raya oscura, baja de 4.5:1). --}}
            <span class="inline-flex rounded bg-base-100"><x-core::conflict-chip :label="'Se empalma con tu '.$card['clash_with']" /></span>
        @elseif ($inQueue)
            <span class="inline-flex h-5.5 shrink-0 items-center gap-1 whitespace-nowrap rounded border border-base-content bg-base-100 px-1.5 text-[12px] font-bold leading-none" data-testid="selection-free"><x-icon name="o-plus-circle" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />Libre</span>
        @else
            <span class="inline-flex items-center gap-1 font-bold"><x-icon name="o-plus-circle" class="h-4 w-4" aria-hidden="true" />Libre</span>
        @endif
        @if ($card['taken'])
            @forelse ($card['rooms'] as $room)
                <x-core::room-link :code="$room" :link="false" class="whitespace-nowrap" />
            @empty
                @if ($inQueue)
                    {{-- Sobre el azul o el lila fuerte, «Sin salón» va sobre blanco: su `warning/10` solo da 2.9:1. --}}
                    <span class="inline-flex rounded bg-base-100"><x-core::missing-chip label="Sin salón" /></span>
                @else
                    <x-core::missing-chip label="Sin salón" />
                @endif
            @endforelse
        @endif
        <span class="sr-only">{{ implode(', ', array_map(fn ($day) => Minutes::dayName($day), $card['days'])) }}</span>
        <span class="ms-auto inline-flex flex-none gap-0.5" aria-hidden="true">
            @foreach ($days as $day)
                <span @class(['inline-grid h-[18px] min-w-[19px] place-items-center rounded-[4px] px-0.5 font-mono text-[11px] font-semibold', $ink['on'] => in_array($day, $card['days'], true), 'border border-dashed '.$ink['off'] => ! in_array($day, $card['days'], true)])>{{ $letters[$day] ?? $day }}</span>
            @endforeach
        </span>
    </span>
    @php
        $outOfProfile = $inQueue && ! $card['in_profile'] && in_array($state, ['free', 'mine', 'clash'], true);
    @endphp
    @if ($outOfProfile)
        <span class="flex flex-wrap items-center gap-1 border-t border-base-content/10 pt-1.5 text-[12px] font-medium text-[color-mix(in_oklab,var(--color-warning)_85%,var(--color-base-content))]">
            <x-icon name="o-exclamation-triangle" class="h-3.5 w-3.5" aria-hidden="true" />Fuera de tu experiencia académica
        </span>
    @endif
    @if ($card['can_assign'])
        <span class="-mx-1 -mb-1 flex justify-end">
            <span class="inline-flex items-center gap-1.5 rounded-field px-2 py-1 text-sm font-semibold" aria-hidden="true"><x-icon name="o-user-plus" class="h-4 w-4" />{{ $card['taken'] ? 'Asignar a otro…' : 'Asignar a…' }}</span>
            <span class="sr-only">Abre para asignar el docente</span>
        </span>
    @endif
</button>
