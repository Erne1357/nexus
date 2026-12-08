{{--
    Declarar un par en el drawer de «Equivalencias de materias» (EXP-03, EXP-04): dos buscadores por clave o nombre, el
    tipo (equivalentes o no) y una nota. `close()` es del x-drawer.
--}}
<div class="flex min-h-full flex-col" data-testid="declare-panel">
    <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
        <div class="min-w-0 flex-1">
            <h2 id="equivalences-drawer-title" class="text-xl font-bold leading-tight">Declarar equivalencia</h2>
            <p class="mt-1 text-neutral">La experiencia en una cuenta igual en la otra. No pasa a una tercera materia.</p>
        </div>
        <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar el panel" />
    </header>

    <x-form wire:submit="declare" no-separator class="flex-1 px-5 pt-4 pb-8">
        @foreach (['a' => ['Primera materia', $pickedA, $optionsA, 'searchA', 'subjectA'], 'b' => ['Segunda materia', $pickedB, $optionsB, 'searchB', 'subjectB']] as $side => [$label, $picked, $options, $searchField, $errorField])
            <fieldset class="space-y-2" data-testid="declare-side-{{ $side }}">
                <legend class="mb-1 font-semibold">{{ $label }}</legend>
                @if ($picked !== null)
                    <div class="flex items-center gap-2 rounded-box border border-base-300 px-3 py-2">
                        <span class="min-w-0 flex-1"><span class="font-mono font-semibold">{{ $picked['code'] }}</span> {{ $picked['name'] }}</span>
                        <x-button label="Cambiar" class="btn-ghost btn-sm" wire:click="pick('{{ $side }}', null)" />
                    </div>
                @else
                    <x-input wire:model.live.debounce.300ms="{{ $searchField }}" placeholder="Clave o nombre" aria-label="Buscar la {{ mb_strtolower($label) }}" icon="o-magnifying-glass" />
                    @if ($options !== [])
                        <ul class="divide-y divide-base-300 rounded-box border border-base-300">
                            @foreach ($options as $option)
                                <li wire:key="option-{{ $side }}-{{ $option['id'] }}">
                                    <button type="button" class="w-full px-3 py-2 text-start hover:bg-base-200" wire:click="pick('{{ $side }}', '{{ $option['id'] }}')">
                                        <span class="font-mono font-semibold">{{ $option['code'] }}</span> {{ $option['name'] }}@if ($option['department'])<span class="text-neutral"> · {{ $option['department'] }}</span>@endif
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
                @error($errorField)
                    <p class="text-sm font-semibold text-error" role="alert">{{ $message }}</p>
                @enderror
            </fieldset>
        @endforeach

        <x-select label="Son…" wire:model="kind" :options="$kinds" />
        <x-textarea label="Nota (opcional)" wire:model="notes" rows="2" placeholder="Por qué son o no son equivalentes" />

        <x-slot:actions>
            <x-button label="Cancelar" class="btn-ghost" @click="close()" />
            <x-button label="Guardar" type="submit" icon="o-check" class="btn-primary" spinner="declare" />
        </x-slot:actions>
    </x-form>
</div>
