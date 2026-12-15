{{--
    «Elige el salón» del drawer del grupo en su turno (maqueta B, «b-drawer» y «b-mapa»): la regla de capacidad en una línea y las
    pestañas Lista y Mapa. Lista: un buscador por clave, edificio o tipo que filtra en el navegador las dos listas;
    «Se pueden elegir» con radio, tipo, lugares, edificio y cuánto le sobra (en ámbar, «Le sobran N lugares», si es una
    sala o un laboratorio con más de 10 de sobra: SEL-03 lo deja elegir con aviso); «No se pueden elegir» en gris con su
    motivo (SEL-01 a SEL-04). Mapa: `scheduling::components.map-picker` en modo «elegir» si existe
    (se monta solo con esta pestaña y una vez por grupo: pesa) o un aviso neutro; debajo, los elegibles que no están en
    el mapa y el salón elegido. Sin ningún elegible, el aviso de que se toma sin salón. Lenguaje de la carga (LV-02): el
    salón elegido y los que no se pueden elegir son `x-core::room-link` (al mapa, si quien mira puede); en «Se pueden
    elegir» la clave va como texto, porque el renglón entero es la etiqueta del radio, y los de «Fuera del mapa» siguen
    siendo botones. Cuánto le sobra va en `x-core::status-badge`.
    Espera $card, $options, $chosen, $mapPicker, $roomTab y $space.
--}}
@use('App\Modules\Facilities\Enums\RoomType')
@use('App\Modules\Staffing\Rules\RoomEligibility')
@use('Illuminate\Support\Str')
@php
    $limited = $card['required_space'] !== 'aula';
    // [tono, texto, icono] de cuánto le sobra al salón; en ámbar y con el triángulo si SEL-03 lo da por sobrado.
    $fit = function (array $room) use ($card): array {
        $slack = $room['capacity'] - $card['capacity'];
        $type = RoomType::tryFrom($room['type']);

        return match (true) {
            isset($room['notice']) => ['warning', $room['notice'], 'o-exclamation-triangle'],
            $slack === 0 => ['success', 'Le queda justo', null],
            $type !== null && RoomEligibility::isOversized($type, $room['capacity'], $card['capacity']) => ['warning', "Le sobran {$slack} lugares", 'o-exclamation-triangle'],
            default => ['success', "Sobran {$slack}", null],
        };
    };
    $typeLabel = fn (string $type): string => RoomType::tryFrom($type)?->label() ?? $type;
    $search = fn (array $room): string => Str::lower(Str::ascii($room['code'].($room['building'] ? " edificio {$room['building']} " : ' ').$typeLabel($room['type'])));
@endphp
<section class="space-y-3" aria-labelledby="selection-room-title" data-testid="selection-rooms">
    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <h3 id="selection-room-title" class="text-base font-bold">Elige el salón</h3>
        <p class="text-[12.5px] text-neutral">
            {{ $space['label'] }} para <span class="font-mono">{{ $card['capacity'] }}</span>:
            @if ($limited)
                de preferencia, de <span class="font-mono">{{ $card['capacity'] }}</span> a <span class="font-mono">{{ $card['capacity'] + 10 }}</span> lugares
            @else
                <span class="font-mono">{{ $card['capacity'] }}</span> lugares o más
            @endif
        </p>
    </div>

    @if ($options['eligible'] === [])
        <div role="note" class="alert alert-warning alert-soft items-start text-sm" data-testid="selection-no-rooms">
            <x-icon name="o-exclamation-triangle" class="mt-0.5 h-5 w-5" aria-hidden="true" />
            <div>
                @if ($options['validated'] ?? true)
                    <p class="font-semibold">No queda ningún salón que se pueda elegir</p>
                    <p>Puedes tomarlo sin salón; lo asigna la jefatura.</p>
                @else
                    <p class="font-semibold">El catálogo de salones de tu departamento aún no está validado</p>
                    <p>El jefe asignará el salón. Puedes tomar el grupo sin salón.</p>
                @endif
            </div>
        </div>
    @else
        <div role="tablist" aria-label="Cómo eliges el salón" class="tabs tabs-border">
            @foreach (['lista' => ['o-list-bullet', 'Lista'], 'mapa' => ['o-map', 'Mapa']] as $tab => [$icon, $label])
                <button type="button" role="tab" aria-selected="{{ $roomTab === $tab ? 'true' : 'false' }}" wire:click="$set('roomTab', '{{ $tab }}')"
                    @class(['tab gap-1.5 max-md:h-11', 'tab-active font-semibold' => $roomTab === $tab]) data-testid="selection-room-tab-{{ $tab }}">
                    <x-icon :name="$icon" class="h-4 w-4" aria-hidden="true" />{{ $label }}
                </button>
            @endforeach
        </div>

        @if ($roomTab === 'mapa')
            <div class="space-y-3" role="tabpanel" aria-label="Mapa">
                @if ($mapPicker)
                    <livewire:scheduling::components.map-picker
                        :eligible="array_values(array_filter(array_column($options['eligible'], 'map_key')))"
                        :rejected="collect($options['rejected'])->filter(fn ($room) => $room['map_key'] !== null)->mapWithKeys(fn ($room) => [$room['map_key'] => $room['reason']])->all()"
                        :campus-id="$card['campus_id']"
                        wire:key="map-picker-{{ $card['group_id'] }}" />
                @else
                    <div class="flex items-center gap-3 rounded-field border border-dashed border-base-300 px-4 py-5 text-sm text-neutral" data-testid="selection-map-placeholder">
                        <x-icon name="o-map" class="h-5 w-5 flex-none" aria-hidden="true" />
                        <p>El mapa aún no está disponible. Elige el salón en la lista.</p>
                    </div>
                @endif

                @php($offMap = array_values(array_filter($options['eligible'], fn ($room) => $room['map_key'] === null)))
                @if ($offMap !== [])
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Fuera del mapa</span>
                        @foreach ($offMap as $room)
                            <button type="button" wire:key="offmap-{{ $room['id'] }}" wire:click="$set('roomId', '{{ $room['id'] }}')" aria-pressed="{{ $chosen && $chosen['id'] === $room['id'] ? 'true' : 'false' }}"
                                @class(['btn btn-sm max-md:h-11', 'btn-primary' => $chosen && $chosen['id'] === $room['id']])>
                                <span class="font-mono">{{ $room['code'] }}</span>@if ($room['building']) <span class="text-[12.5px] opacity-80">{{ $room['building'] }}</span>@endif
                            </button>
                        @endforeach
                    </div>
                @endif

                @if ($chosen)
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm" data-testid="selection-room-chosen">
                        <x-icon name="o-map-pin" class="h-4 w-4 text-neutral" aria-hidden="true" />
                        <x-core::room-link :id="$chosen['id']" :code="$chosen['code']" />
                        <span>{{ $typeLabel($chosen['type']) }}, <span class="font-mono">{{ $chosen['capacity'] }}</span> lugares{{ $chosen['building'] ? ', edificio '.$chosen['building'] : '' }}</span>
                        <x-core::status-badge :tone="$fit($chosen)[0]" :label="$fit($chosen)[1]" :icon="$fit($chosen)[2]" class="badge-sm" />
                    </p>
                @endif
            </div>
        @else
            <div class="space-y-3" role="tabpanel" aria-label="Lista"
                x-data="{
                    q: '',
                    fold(text) { return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim() },
                    shows(item) { return item.dataset.search.includes(this.fold(this.q)) },
                    any(block) { return [...block.querySelectorAll('li[data-search]')].some((item) => this.shows(item)) },
                }">
                <label class="input w-full max-md:h-11">
                    <x-icon name="o-magnifying-glass" class="h-4 w-4 text-neutral" aria-hidden="true" />
                    <input type="search" x-model="q" placeholder="Clave, edificio o tipo" aria-label="Buscar salón" autocomplete="off" data-testid="selection-room-search" />
                </label>
                <p x-show="! any($root)" style="display: none" role="status" class="text-sm text-neutral" data-testid="selection-room-search-empty">Ningún salón coincide con la búsqueda.</p>
                <fieldset x-show="any($el)">
                    <legend class="mb-1.5 flex w-full items-center gap-2 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Se pueden elegir <span class="font-mono">{{ count($options['eligible']) }}</span></legend>
                    <ul class="divide-y divide-base-300 overflow-hidden rounded-field border border-base-300">
                        @foreach ($options['eligible'] as $room)
                            <li wire:key="room-{{ $room['id'] }}" x-show="shows($el)" data-search="{{ $search($room) }}">
                                <label @class(['flex cursor-pointer items-center gap-3 px-3 py-2.5 hover:bg-base-200', 'bg-secondary/60' => $chosen && $chosen['id'] === $room['id']])>
                                    <input type="radio" class="radio radio-sm" name="selection-room" value="{{ $room['id'] }}" wire:model.live="roomId" />
                                    <span class="w-20 flex-none"><x-core::room-link :code="$room['code']" :link="false" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block">{{ $typeLabel($room['type']) }}, <span class="font-mono">{{ $room['capacity'] }}</span> lugares</span>
                                        @if ($room['building'])
                                            <span class="block text-[12.5px] text-neutral">Edificio {{ $room['building'] }}</span>
                                        @endif
                                    </span>
                                    <x-core::status-badge :tone="$fit($room)[0]" :label="$fit($room)[1]" :icon="$fit($room)[2]" class="badge-sm" />
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
                @if ($options['rejected'] !== [])
                    <div x-show="any($el)">
                        <p class="mb-1.5 flex items-center gap-2 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">No se pueden elegir <span class="font-mono">{{ count($options['rejected']) }}</span></p>
                        <ul class="divide-y divide-base-300 overflow-hidden rounded-field border border-base-300 text-neutral">
                            @foreach ($options['rejected'] as $room)
                                <li wire:key="rejected-{{ $room['id'] }}" x-show="shows($el)" data-search="{{ $search($room) }}" class="flex items-center gap-3 px-3 py-2.5">
                                    <span class="h-4 w-4 flex-none" aria-hidden="true"></span>
                                    <span class="w-20 flex-none"><x-core::room-link :id="$room['id']" :code="$room['code']" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block">{{ $typeLabel($room['type']) }}, <span class="font-mono">{{ $room['capacity'] }}</span> lugares</span>
                                        @if ($room['building'])
                                            <span class="block text-[12.5px]">Edificio {{ $room['building'] }}</span>
                                        @endif
                                    </span>
                                    <span class="inline-flex items-center gap-1 text-end text-[12.5px] font-medium"><x-icon name="o-no-symbol" class="h-3.5 w-3.5 flex-none" aria-hidden="true" />{{ $room['reason'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif
    @endif
    @error('room')
        <p class="text-sm font-semibold text-error" role="alert">{{ $message }}</p>
    @enderror
</section>
