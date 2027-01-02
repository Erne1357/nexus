{{--
    El editor del mapa (MP-06): encabezado, pestañas por grupo de elementos y dos columnas. Izquierda: la lista de la
    pestaña (o, con `editingId` o `creating`, el lugar del formulario); derecha: el visor del borrador (facilities::map.stage
    con la dirección del borrador). Sin la bandera `nexus.campus_map_3d` queda un aviso en lugar del visor. Sin mapa en la
    base, el aviso del comando que lo carga.

    Cada pestaña lleva su botón de alta (`$newLabel`) y su formulario. La de Espacios (dentro de un edificio, sin pestaña en la barra) lleva la cabecera «← edificio» y los botones de piso;
    la de Estacionamientos, su filtro de estacionamiento (`$parkingOptions`), y su alta pide primero el estacionamiento.

    Alpine conecta la página con el modo de edición del visor (resources/js/ubicatec/edit.js): `sync()` le dice la pestaña,
    lo que el formulario tiene abierto y, en Espacios, el edificio y el piso de los filtros (el visor abre ese edificio por
    dentro) cada vez que cambian y cada vez que el visor queda listo (`ubicatec:ready`, que se repite después de cada
    guardado); un clic en el visor llega como `map-element-picked` y `map-point-picked`. Con un formulario abierto el clic
    solo lee el punto: no abre el elemento tocado, para no perder lo tecleado.

    «Copiar» escribe la coordenada leída en el portapapeles. Si el navegador no lo ofrece (página sin HTTPS) o niega el
    permiso, deja la coordenada seleccionada para copiarla a mano y lo dice en el botón («Cópiala a mano», sin nombrar
    teclas: no son las mismas en cada sistema); nunca abre un diálogo.
--}}
<div
    x-data="{
        copyLabel: 'Copiar',
        copy() {
            const point = this.$refs.point;
            (navigator.clipboard?.writeText(point.textContent) ?? Promise.reject()).then(
                () => { this.copyLabel = 'Copiado'; },
                () => { window.getSelection().selectAllChildren(point); this.copyLabel = 'Cópiela a mano'; },
            );
        },
        sync() {
            const mode = {
                tab: this.$wire.tab,
                selected: this.$wire.editingId ?? (this.$wire.creating ? 'new' : null),
                building: this.$wire.interiorId,
                floor: this.$wire.floorFilter,
                marked: this.$wire.markedTreeIds,
            };
            if (mode.tab === 'trees') mode.selected = this.$wire.selectedTreeId;
            window.UbicaTec?.enableEdit?.(mode);
        },
        pick(id) {
            if (this.$wire.editingId === null && ! this.$wire.creating) this.$wire.pickElement(id);
        },
    }"
    x-effect="sync()"
    x-on:ubicatec:ready.window="sync()"
    x-on:map-element-picked.window="pick($event.detail.id)"
    x-on:map-tree-placed.window="$wire.addTree($event.detail.x, $event.detail.z)"
    x-on:map-tree-moved.window="$wire.moveTree($event.detail.id, $event.detail.x, $event.detail.z)"
    x-on:map-tree-removed.window="$wire.removeTree($event.detail.id)"
    x-on:map-point-picked.window="copyLabel = 'Copiar'; $wire.readPoint($event.detail.x, $event.detail.z)"
>
    <x-header title="Editor del mapa" size="text-[1.625rem] md:text-3xl" weight="font-bold" class="mb-6!" use-h1 separator progress-indicator>
        <x-slot:subtitle class="max-w-prose text-sm text-neutral!">
            El borrador del mapa del campus: lo que se edita aquí no se ve en el Inicio hasta publicarlo.
        </x-slot:subtitle>
        @if ($campus !== null)
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2" data-testid="map-editor-publish-bar">
                    <span class="text-sm tabular-nums" data-testid="map-editor-unpublished">Cambios sin publicar: {{ $unpublished }}</span>
                    @if ($missingTerrain)
                        <x-core::status-badge tone="error" label="Falta el terreno del campus." />
                    @elseif ($violationCount > 0)
                        <x-core::status-badge tone="error" label="Fuera de regla: {{ $violationCount }}" />
                    @endif
                    <x-button label="Versiones" icon="o-clock" class="btn-outline btn-sm" wire:click="$set('showVersions', true)" data-testid="map-editor-versions" />
                    <x-button label="Publicar" icon="o-arrow-up-tray" class="btn-primary btn-sm" wire:click="$set('showPublish', true)" data-testid="map-editor-publish" />
                </div>
            </x-slot:actions>
        @endif
    </x-header>

    @if ($campus === null)
        <x-alert icon="o-information-circle" class="alert-warning" data-testid="map-editor-empty">
            El mapa todavía no está en la base. Corre <code class="font-mono">php artisan facilities:import-campus-map</code> para cargarlo.
        </x-alert>
    @else
        <div role="tablist" aria-label="Grupos de elementos del mapa" class="tabs tabs-border mb-4 flex-nowrap overflow-x-auto" data-testid="map-editor-tabs">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}" data-testid="tab-{{ $key }}"
                    wire:click="$set('tab', '{{ $key }}')" @class(['tab shrink-0', 'tab-active font-bold' => $activeTab === $key])>
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
            <div data-testid="map-editor-left">
                {{-- Árboles va primero: no tiene formulario, y `creating` es del navegador. --}}
                @if ($treeCount !== null)
                    <div class="space-y-3" data-testid="map-editor-trees">
                        <p class="text-lg font-bold tabular-nums" data-testid="map-trees-count">{{ number_format($treeCount) }} {{ $treeCount === 1 ? 'árbol' : 'árboles' }}</p>
                        <p class="text-sm text-neutral">Toque el suelo para agregar un árbol, arrástrelo para moverlo y, con uno elegido, oprima Supr (o Retroceso) para quitarlo.</p>
                        @if (count($markedTreeIds) > 0)
                            <x-alert icon="o-exclamation-triangle" class="alert-warning" data-testid="map-trees-marked">
                                {{ count($markedTreeIds) }} {{ count($markedTreeIds) === 1 ? 'árbol' : 'árboles' }} en rojo. Dentro de un edificio, un árbol no se publica; fuera del terreno, impide publicar. Muévalo o quítelo.
                            </x-alert>
                        @endif
                        @if ($selectedTreeId !== null)
                            <x-button label="Quitar árbol" icon="o-trash" class="btn-ghost btn-sm text-error" wire:click="removeTree('{{ $selectedTreeId }}')" spinner="removeTree" data-testid="map-tree-remove" />
                        @endif
                    </div>
                @elseif ($editingId !== null || $creating)
                    <div data-testid="map-editor-form-slot">
                        <x-button :label="$tab === 'spaces' && $buildingElement !== null ? 'Volver a '.$buildingElement->listLabel : 'Volver a la lista'" icon="o-arrow-left" class="btn-ghost btn-sm mb-3" wire:click="closeForm" />
                        <livewire:facilities::components.map-element-form :tab="$tab" :element-id="$editingId" :parent-id="$containerId" :floor="$floorFilter" :key="$formKey" />
                    </div>
                @else
                    <div class="mb-3 flex flex-wrap items-center gap-3">
                        <x-input wire:model.live.debounce.300ms="search" placeholder="Buscar por nombre o clave" aria-label="Buscar elementos" icon="o-magnifying-glass" clearable class="flex-1" />
                        <x-checkbox wire:model.live="withHidden" label="Con ocultos" />
                        @if ($newLabel !== null)
                            <x-button :label="$newLabel" icon="o-plus" class="btn-outline btn-sm" wire:click="startCreating" spinner="startCreating" data-testid="map-editor-new" />
                        @endif
                    </div>

                    @if ($buildingElement !== null)
                        <div class="mb-3 flex flex-wrap items-center gap-3" data-testid="map-editor-filters">
                            <x-button :label="'← '.$buildingElement->listLabel" class="btn-ghost btn-sm" wire:click="backToBuilding" data-testid="map-building-back" />
                            @if (($buildingElement->attributes['floors'] ?? 1) > 1)
                                <div class="join" role="group" aria-label="Piso">
                                    @foreach ([1, 2] as $floor)
                                        <button type="button" wire:click="$set('floorFilter', {{ $floor }})" data-testid="map-floor-{{ $floor }}" aria-pressed="{{ $floorFilter === $floor ? 'true' : 'false' }}"
                                            @class(['btn btn-sm join-item', 'btn-primary' => $floorFilter === $floor])>Piso {{ $floor }}</button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($parkingOptions !== null)
                        <div class="mb-3" data-testid="map-editor-filters">
                            <x-select wire:model.live="parkingFilter" :options="$parkingOptions" placeholder="Todos los estacionamientos" placeholder-value="" aria-label="Estacionamiento" data-testid="map-filter-parking" />
                        </div>
                        @if ($newLabel === null)
                            <p class="mb-3 text-sm text-neutral">Elija un estacionamiento para dar de alta una fila.</p>
                        @endif
                    @endif

                    <ul class="divide-y divide-base-300 overflow-hidden rounded-box border border-base-300 bg-base-100">
                        @forelse ($rows as $element)
                            <li data-testid="map-element-row" wire:key="element-{{ $element->id }}">
                                <button type="button" wire:click="edit('{{ $element->id }}')" @class(['flex w-full items-center justify-between gap-2 px-3 py-2 text-left hover:bg-base-200', 'text-neutral' => ! $element->is_active])>
                                    <span class="min-w-0 truncate">{{ $element->listLabel }}</span>
                                    <span class="flex shrink-0 items-center gap-1">
                                        @if (in_array($element->id, $violationIds, true))
                                            <x-core::status-badge tone="error" label="Fuera de regla" />
                                        @endif
                                        {{-- Una entrada que nadie ha confirmado: guardarla desde su formulario la confirma. --}}
                                        @if ($element->attributes['estimated'] ?? false)
                                            <x-core::status-badge tone="warning" label="Estimada" />
                                        @endif
                                        @unless ($element->is_active)
                                            <x-core::status-badge tone="neutral" label="Oculto" />
                                        @endunless
                                    </span>
                                </button>
                            </li>
                        @empty
                            <li class="px-3 py-6 text-center text-sm text-neutral">No hay elementos en esta pestaña.</li>
                        @endforelse
                    </ul>

                    <div class="mt-3">{{ $rows->links() }}</div>
                @endif

                @if ($pointRead !== null)
                    <p class="mt-3 flex flex-wrap items-center gap-2 text-sm" data-testid="map-editor-point">
                        Punto leído: <span class="font-mono" x-ref="point">{{ $pointRead }}</span>
                        <x-button class="btn-ghost btn-xs" icon="o-clipboard-document" data-testid="map-editor-copy" x-on:click="copy()">
                            <span x-text="copyLabel">Copiar</span>
                        </x-button>
                    </p>
                @endif
            </div>

            <div>
                @if (config('nexus.campus_map_3d'))
                    @assets
                        @vite(['resources/css/ubicatec.css', 'resources/js/ubicatec/main.js'])
                    @endassets
                    @include('facilities::map.stage', ['map' => [], 'mapUrl' => route('facilities.map.draft'), 'lugar' => null, 'class' => 'ut-editor relative h-[70vh] min-h-96 w-full overflow-hidden rounded-box', 'testid' => 'map-editor-stage'])
                @else
                    <div data-testid="map-editor-static" class="flex h-48 items-center justify-center rounded-box bg-base-200 text-sm text-base-content/70">
                        El mapa en 3D está apagado en este entorno.
                    </div>
                @endif
            </div>
        </div>

        @include('facilities::map-editor.publish-modal')
        @include('facilities::map-editor.versions-drawer')
    @endif
</div>
