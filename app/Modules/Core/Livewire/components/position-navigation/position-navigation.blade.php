{{--
    El menú por puesto (MN-10, DESIGN.md «Navigation» y maquetas D del menú por puesto). Una sola columna de 288 px en
    escritorio; en tableta, la franja de 64 px con el icono y el nombre de cada sección, y la liebre abre la columna encima;
    en el celular, la liebre abre la misma columna como hoja. El estado abierto es <body data-menu> (nexusShell); buscar es
    positionSearch. Escritorio nunca abre: la columna ya está. Cada enlace lleva su nombre en data-e, que es lo que busca.
--}}
@php
    $entryClass = 'relative mx-1 my-px flex min-h-9 min-w-0 items-center gap-2.5 rounded-md px-2.5 py-1.5 text-base-content hover:bg-base-200 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-[current=page]:bg-secondary aria-[current=page]:font-bold aria-[current=page]:before:size-1.5 aria-[current=page]:before:flex-none aria-[current=page]:before:rounded-full aria-[current=page]:before:bg-accent max-md:min-h-11';
    $headingClass = 'mx-1 mt-4 mb-1 flex items-center gap-2 px-2.5 text-[13.5px] font-bold text-base-content';
    $railClass = 'flex w-14 flex-none flex-col items-center gap-1 rounded-lg px-0.5 py-1.5 text-center text-[11px]/[1.15] hyphens-manual text-secondary-muted hover:text-base-content focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-[current=page]:bg-base-100 aria-[current=page]:text-base-content';
@endphp
<div class="text-sm/[1.45]">
    {{-- Velo detrás de la columna abierta en tableta y celular; un clic fuera la cierra. --}}
    <div
        aria-hidden="true"
        x-on:click="closeMenu()"
        class="pointer-events-none fixed inset-x-0 top-(--shell-top) bottom-0 z-[22] bg-band/35 opacity-0 transition-opacity duration-[350ms] ease-settle motion-reduce:transition-none in-data-[menu=open]:pointer-events-auto in-data-[menu=open]:opacity-100 {{ $bare ? '' : 'desktop:hidden' }}"
    ></div>

    <nav
        id="nexus-menu"
        data-position
        @if ($bare) data-bare @endif
        aria-label="Navegación principal"
        x-data="positionSearch"
        class="fixed top-(--shell-top) bottom-0 left-0 z-[24] flex"
    >
        {{-- La franja de la tableta: cerrada solo se ve de 768 a 1199 px; abierta la cubre la columna. --}}
        <div data-position-rail class="hidden w-16 flex-col items-center gap-1 overflow-y-auto bg-secondary py-3 md:max-desktop:not-in-data-[menu=open]:flex {{ $bare ? 'desktop:not-in-data-[menu=open]:flex' : '' }}">
            <a href="{{ $myPosition['href'] }}" wire:navigate @if ($myPosition['current']) aria-current="page" @endif class="{{ $railClass }}">
                <x-icon name="o-identification" class="w-[18px] h-[18px]" />
                <span>Mi puesto</span>
            </a>
            <a href="{{ $map['href'] }}" wire:navigate @if ($bare) data-menu-home @endif @if ($map['current']) aria-current="page" @endif class="{{ $railClass }}">
                <x-icon name="o-map" class="w-[18px] h-[18px]" />
                <span>Mapa del campus</span>
            </a>

            @if ($sections !== [])
                <span aria-hidden="true" class="my-1 h-px w-7 flex-none bg-base-content/15"></span>
            @endif

            @foreach ($sections as $section)
                @php($first = array_find($section['entries'], fn ($entry) => $entry->closedReason === null) ?? ($section['fold']['rest'][0]['entries'][0] ?? null))
                @if ($first !== null)
                    <a href="{{ route($first->item->route) }}" wire:navigate class="{{ $railClass }}">
                        <x-icon :name="$section['icon']" class="w-[18px] h-[18px]" />
                        <span>{{ $section['railName'] }}</span>
                    </a>
                @endif
            @endforeach
        </div>

        {{-- La columna: siempre en escritorio; en tableta y celular, solo con el menú abierto. --}}
        <div
            data-position-column
            class="hidden h-full w-72 flex-col gap-0.5 overflow-y-auto overscroll-contain border-e border-base-300 bg-base-100 px-2 pt-3.5 pb-8 [scrollbar-color:var(--color-base-300)_transparent] [scrollbar-width:thin] {{ $bare ? 'in-data-[menu=open]:shadow-float' : 'desktop:flex max-desktop:in-data-[menu=open]:shadow-float' }} in-data-[menu=open]:flex max-md:w-screen max-md:border-e-0 max-md:px-3"
        >
            <label class="mx-1 mb-2 flex h-11 items-center gap-2.5 rounded-lg border-2 border-primary bg-base-100 px-3 ring-4 ring-primary/10">
                <x-icon name="o-magnifying-glass" class="w-[18px] h-[18px] text-secondary-muted" />

                <input
                    id="nexus-menu-search"
                    type="search"
                    autocomplete="off"
                    aria-label="Buscar en el menú"
                    placeholder="Busque una pantalla…"
                    x-model="query"
                    x-on:keydown.enter.prevent="openFirst()"
                    class="min-w-0 flex-1 bg-transparent text-base text-base-content caret-primary outline-none placeholder:text-secondary-muted [&::-webkit-search-cancel-button]:hidden"
                />

                <kbd class="font-mono text-xs font-semibold text-secondary-muted max-desktop:hidden">Esc</kbd>
            </label>

            {{-- La ficha del puesto, con el cambio de puesto (MN-11): directo con dos puestos; con más, abre el selector de la credencial. --}}
            <div class="mx-1 mb-1 rounded-md bg-base-200 px-3 py-2">
                <p class="font-bold">{{ $position }}</p>
                @if ($unit)
                    <p class="text-neutral">{{ $unit }}</p>
                @endif
                @if ($switch !== null)
                    @php($switchClass = 'mt-1 -ms-1 inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-md px-1 text-sm font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-primary max-md:min-h-11')
                    @if ($switch['mode'] === 'direct')
                        <button type="button" wire:click="switchTo('{{ $switch['role'] }}')" data-switch="direct" class="{{ $switchClass }}">
                            <x-icon name="o-arrows-right-left" class="w-4 h-4" />
                            <span>Cambiar a {{ $switch['name'] }}</span>
                        </button>
                    @else
                        <button type="button" x-on:click="closeMenu(); toggleCard()" data-switch="selector" class="{{ $switchClass }}">
                            <x-icon name="o-arrows-right-left" class="w-4 h-4" />
                            <span>Cambiar de puesto</span>
                        </button>
                    @endif
                @endif
            </div>

            <div class="contents">
                <a href="{{ $myPosition['href'] }}" wire:navigate data-e="Mi puesto" data-label="Mi puesto" x-show="matches($el.dataset.e)" @if ($myPosition['current']) aria-current="page" @endif class="{{ $entryClass }}">
                    <span>Mi puesto</span>
                </a>
                <a href="{{ $map['href'] }}" wire:navigate data-e="Mapa del campus" data-label="Mapa del campus" @if (! $bare) data-menu-home @endif x-show="matches($el.dataset.e)" @if ($map['current']) aria-current="page" @endif class="{{ $entryClass }}">
                    <span>Mapa del campus</span>
                    <x-icon name="o-map" class="ms-auto w-4 h-4 text-neutral" />
                </a>
            </div>

            @foreach ($sections as $section)
                @php($fold = $section['fold'])
                <section x-show="hasMatch($el)" data-section="{{ $section['section']->value }}" aria-label="{{ $section['name'] }}">
                    @if ($headings && $section['label'] !== '')
                        <h2 data-section="{{ $section['section']->value }}" class="{{ $headingClass }}">
                            <x-icon :name="$section['icon']" class="w-4 h-4 flex-none text-secondary-muted" />
                            <span class="truncate">{{ $section['label'] }}</span>
                        </h2>
                    @endif

                    @if ($fold !== null)
                        <p data-now class="mx-1 mt-1.5 mb-1 flex items-start gap-2 px-2.5 text-[13px]/[1.35]">
                            <span aria-hidden="true" class="mt-1.5 size-2 flex-none rounded-full bg-accent"></span>
                            <span>
                                Ahora: <b>{{ implode(' · ', $fold['now']) }}</b>
                                @if ($section['closes'])
                                    <small class="block text-neutral">{{ $section['closes'] }}</small>
                                @endif
                            </span>
                        </p>
                    @endif

                    @foreach ($section['entries'] as $entry)
                        @if ($entry->closedReason !== null)
                            {{-- MN-13: se ve en gris y no abre. --}}
                            <span
                                role="link"
                                aria-disabled="true"
                                title="{{ $entry->closedReason }}"
                                data-e="{{ $entry->item->label }}" data-label="{{ $entry->item->label }}"
                                x-show="matches($el.dataset.e)"
                                class="mx-1 my-px flex min-h-9 min-w-0 cursor-not-allowed items-center gap-2.5 rounded-md px-2.5 py-1.5 text-base-content/45 max-md:min-h-11"
                            >
                                <span class="truncate">{{ $entry->item->label }}</span>
                            </span>
                            @continue
                        @endif

                        <a
                            href="{{ route($entry->item->route) }}"
                            wire:navigate
                            data-e="{{ $entry->item->label }}" data-label="{{ $entry->item->label }}"
                            x-show="matches($el.dataset.e)"
                            @if ($route !== null && $entry->item->owns($route)) aria-current="{{ $entry->item->route === $route ? 'page' : 'true' }}" @endif
                            class="{{ $entryClass }}"
                        >
                            <span class="truncate">{{ $entry->item->label }}</span>
                        </a>
                    @endforeach

                    @if ($fold !== null)
                        <details
                            data-more
                            data-open="{{ $fold['open'] ? '1' : '0' }}"
                            @if ($fold['open']) open @endif
                            x-effect="syncFold($el)"
                            class="mx-1 mt-1 [&[open]>summary_.chev]:rotate-90"
                        >
                            <summary class="flex min-h-9 cursor-pointer list-none items-center gap-2.5 rounded-md px-2.5 py-1.5 text-neutral hover:bg-base-200 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary max-md:min-h-11 [&::-webkit-details-marker]:hidden">
                                <span>Otras etapas</span>
                                <span class="rounded-full bg-base-200 px-2 font-mono text-xs/5 font-semibold">{{ $section['restCount'] }}</span>
                                <x-icon name="o-chevron-right" class="chev ms-auto w-4 h-4 transition-transform motion-reduce:transition-none" />
                            </summary>

                            @foreach ($fold['rest'] as $group)
                                <div x-show="hasMatch($el)" data-group="{{ $group['group']->value }}">
                                    <p class="px-2.5 pt-2.5 pb-1 text-[11.5px] font-medium tracking-[.09em] text-neutral uppercase">{{ $group['group']->label() }}</p>

                                    @foreach ($group['entries'] as $entry)
                                        <a
                                            href="{{ route($entry->item->route) }}"
                                            wire:navigate
                                            data-e="{{ $entry->item->label }}" data-label="{{ $entry->item->label }}"
                                            x-show="matches($el.dataset.e)"
                                            @if ($route !== null && $entry->item->owns($route)) aria-current="{{ $entry->item->route === $route ? 'page' : 'true' }}" @endif
                                            class="{{ $entryClass }}"
                                        >
                                            <span class="truncate">{{ $entry->item->label }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            @endforeach
                        </details>
                    @endif
                </section>
            @endforeach

            <p data-position-empty x-show="searching() && !hasMatch($root)" style="display: none" class="px-3 py-2 text-neutral">Sin resultados</p>
        </div>
    </nav>
</div>
