{{--
    La ficha de un grupo en su renglón de hora (maqueta A, «gc»; legibilidad revisada el 5 de diciembre de 2026): clave ·
    grupo y el espacio con su cupo en un solo dato («Sala para 30»); la materia en negritas en dos renglones; quién lo tiene
    («Libre», «Tú» en píldora o «Asignado», sin el nombre: SEL-05) con el salón (o «Sin salón»), o «Choca con tu …» en su
    lugar, y los días como marcas L M Mi J V. Libre con borde sólido; todo grupo asignado en lila (`standing-seleccionada`,
    pedido del usuario: «las materias asignadas en morado»): el de otro docente con filete lila y «Asignado», el tuyo con
    barra de 4 px a la izquierda y «Tú»; si te choca, rayado. «Fuera de tu experiencia académica» va al pie, bajo
    un filete; para quien asigna, «Asignar a…». Toda la ficha abre el drawer del grupo.
    Espera $card, $days (los del horario) y $inQueue (si quien ve está en la cola).
--}}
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
    $room = $card['rooms'] === [] ? null : implode(', ', $card['rooms']);
    $letters = [1 => 'L', 2 => 'M', 3 => 'Mi', 4 => 'J', 5 => 'V', 6 => 'S'];
@endphp
<button type="button" wire:key="card-{{ $card['starts_at'] }}-{{ $card['group_id'] }}" data-testid="selection-card-{{ $card['group_id'] }}"
    wire:click="$dispatchTo('staffing::components.selection-group-drawer', 'open-selection-group', { id: '{{ $card['group_id'] }}' })"
    @class([
        'grid min-w-0 content-start gap-1.5 rounded-field border px-3 py-2.5 text-start focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary',
        'border-base-content/50 bg-base-100 hover:bg-base-200' => $state === 'free',
        'border-standing-seleccionada-border/50 bg-standing-seleccionada text-standing-seleccionada-content hover:border-standing-seleccionada-border' => $state === 'taken',
        'border-s-4 border-standing-seleccionada-border bg-standing-seleccionada text-standing-seleccionada-content hover:border-standing-seleccionada-content' => $state === 'mine',
        'border-dashed border-base-content/30 bg-[image:repeating-linear-gradient(135deg,var(--color-base-100)_0_7px,var(--color-base-200)_7px_14px)] text-neutral hover:border-base-content/50' => $state === 'clash',
    ])>
    <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
        <b class="font-mono text-[13.5px] font-semibold whitespace-nowrap">{{ $card['subject_code'] }}<span class="mx-1 text-neutral" aria-hidden="true">·</span>{{ $card['group_code'] }}</b>
        @if ($card['time'])
            <span class="font-mono text-[12.5px] whitespace-nowrap text-neutral">{{ $card['time'] }}</span>
        @endif
        <span class="ms-auto inline-flex flex-none items-center gap-1 text-[12.5px] font-medium whitespace-nowrap" title="{{ $space['label'] }} para {{ $card['capacity'] }} lugares">
            <x-icon :name="$space['icon']" class="h-4 w-4" aria-hidden="true" /><span aria-hidden="true">{{ $space['short'] }}</span><span class="sr-only">{{ $space['label'] }}</span>
            <span class="text-neutral">para</span>
            <span class="font-mono font-semibold">{{ $card['capacity'] }}</span><span class="sr-only"> lugares</span>
        </span>
    </span>
    <span class="line-clamp-2 min-h-[2.6em] text-[15px] font-bold leading-snug" title="{{ $card['subject_name'] }}">{{ $card['subject_name'] }}</span>
    <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-[13px]">
        @if ($state === 'mine')
            <span class="badge badge-sm gap-1 border-standing-seleccionada-content bg-standing-seleccionada-content font-bold text-standing-seleccionada"><x-icon name="o-check-circle" class="h-3.5 w-3.5" aria-hidden="true" />Tú</span>
        @elseif ($card['taken'])
            <span class="badge badge-sm gap-1 border-standing-seleccionada-border bg-transparent font-semibold text-standing-seleccionada-content" data-testid="selection-taken"><x-icon name="o-lock-closed" class="h-3 w-3" aria-hidden="true" />Asignado</span>
        @elseif ($state === 'clash')
            <span class="inline-flex items-center gap-1 font-bold text-error"><x-icon name="o-x-circle" class="h-4 w-4" aria-hidden="true" />Choca con tu {{ $card['clash_with'] }}</span>
        @else
            <span class="inline-flex items-center gap-1 font-bold"><x-icon name="o-plus-circle" class="h-4 w-4" aria-hidden="true" />Libre</span>
        @endif
        @if ($card['taken'])
            @if ($room !== null)
                <b class="font-mono whitespace-nowrap">{{ $room }}</b>
            @else
                <span class="inline-flex items-center gap-1 text-[12.5px] font-semibold whitespace-nowrap text-warning"><x-icon name="o-exclamation-triangle" class="h-3.5 w-3.5" aria-hidden="true" />Sin salón</span>
            @endif
        @endif
        <span class="sr-only">{{ implode(', ', array_map(fn ($day) => Minutes::dayName($day), $card['days'])) }}</span>
        <span class="ms-auto inline-flex flex-none gap-0.5" aria-hidden="true">
            @foreach ($days as $day)
                <span @class(['inline-grid h-[18px] min-w-[19px] place-items-center rounded-[4px] px-0.5 font-mono text-[11px] font-semibold', 'bg-neutral text-neutral-content' => in_array($day, $card['days'], true), 'border border-dashed border-neutral/60 text-neutral' => ! in_array($day, $card['days'], true)])>{{ $letters[$day] ?? $day }}</span>
            @endforeach
        </span>
    </span>
    @php
        $outOfProfile = $inQueue && ! $card['in_profile'] && in_array($state, ['free', 'mine', 'clash'], true);
    @endphp
    @if ($outOfProfile)
        <span class="flex flex-wrap items-center gap-1 border-t border-base-content/10 pt-1.5 text-[12px] font-medium text-warning">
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
