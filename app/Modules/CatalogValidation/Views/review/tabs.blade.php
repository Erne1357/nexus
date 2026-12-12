{{--
    La fila de pestañas de la validación de catálogos (Tablero y un catálogo por pestaña, con su estado y «N/M» revisados
    mientras no está validado, CV7), la misma en la lista de la revisión (catalog-validation::pages.review, `$live`: cada
    pestaña cambia el catálogo sin recargar) y en la página de un plan (catalog-validation::pages.review-plan, sin `$live`:
    enlaces normales a la revisión). `$tabs` son las revisiones del dueño (`catalog`, `status`, `reviewed`), `$ownerId` el
    `?department=` y `$selected` el catálogo seleccionado, o null para el Tablero.
--}}
<div role="tablist" aria-label="Catálogos" class="tabs tabs-border mb-4 flex-nowrap overflow-x-auto" data-testid="review-tabs">
    <a role="tab" href="{{ route('catalog-validation.review', ['department' => $ownerId]) }}" @if ($live) wire:click.prevent="$set('catalog', '')" @endif aria-selected="{{ $selected === null ? 'true' : 'false' }}" data-testid="tab-board" @class(['tab shrink-0 gap-2', 'tab-active font-bold' => $selected === null])>
        <x-icon name="o-squares-2x2" class="h-4 w-4" aria-hidden="true" />Tablero
    </a>
    @foreach ($tabs as $tab)
        @php($tabCatalog = $tab['catalog'])
        @php([$tabIcon, $tabTone] = match ($tab['status']) {
            \App\Modules\CatalogValidation\Enums\ReviewStatus::Validated => ['o-check-circle', 'text-success'],
            \App\Modules\CatalogValidation\Enums\ReviewStatus::InReview => ['o-clock', 'text-info'],
            default => ['o-minus-circle', 'text-warning'],
        })
        <a wire:key="tab-{{ $tabCatalog->value }}" role="tab" href="{{ route('catalog-validation.review', ['department' => $ownerId, 'catalogo' => $tabCatalog->value]) }}" @if ($live) wire:click.prevent="$set('catalog', '{{ $tabCatalog->value }}')" @endif aria-selected="{{ $selected === $tabCatalog ? 'true' : 'false' }}" data-testid="tab-{{ $tabCatalog->value }}" @class(['tab shrink-0 gap-2', 'tab-active font-bold' => $selected === $tabCatalog])>
            {{ $tabCatalog->label() }}
            @if ($tab['status'] !== \App\Modules\CatalogValidation\Enums\ReviewStatus::Validated)
                <span class="font-mono text-xs font-normal text-neutral tabular-nums" data-testid="tab-reviewed-{{ $tabCatalog->value }}">{{ $tab['reviewed']['reviewed'] }}/{{ $tab['reviewed']['total'] }}<span class="sr-only"> revisados</span></span>
            @endif
            <x-icon :name="$tabIcon" :class="'h-4 w-4 '.$tabTone" aria-hidden="true" />
            <span class="sr-only">{{ $tab['status']->label() }}</span>
        </a>
    @endforeach
</div>
