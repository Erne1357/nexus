{{--
    La página de un plan en la revisión de Planes (maqueta A, `.impeccable/mocks/decision/revision-escolares-2026-12/a-plan.html`;
    RE1, RE5, RE10): el regreso a «Planes de estudio», las pestañas de la revisión (Planes seleccionada), el encabezado del
    plan con «Marcar plan revisado» (catalog-validation::review-plan.header), la leyenda y, desde `lg`, la bandeja «Por colocar»
    a la izquierda de la retícula (core::semester-grid.frame con el tronco común y las especialidades abiertas); debajo, las
    bandas plegadas (collapsed-bands). Tocar una materia abre el drawer (x-drawer a la derecha, a pantalla completa en celular)
    con sus datos, su lugar y su seriación (subject-drawer). Debajo de 768 px la bandeja va arriba y los semestres se apilan.
    Sin marca ni avance por materia (RE10). Quien corrige (`$canEditGrid`) arrastra los mosaicos entre semestres y alturas (`moveTile`), agrega materias por semestre (+) y edita el lugar y la seriación en el drawer (1.167).
--}}
<div class="space-y-5" data-testid="review-plan">
    <x-core::back-link :href="$backUrl" label="Planes de estudio" data-testid="back-to-plans" />

    @include('catalog-validation::review.tabs', ['tabs' => $tabs, 'ownerId' => \App\Modules\CatalogValidation\Queries\ReviewOwner::SCHOOL_SERVICES, 'selected' => \App\Modules\CatalogValidation\Enums\Catalog::StudyPlans, 'live' => false])

    @foreach (['status', 'record', 'records'] as $key)
        @error($key)
            <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft text-sm" :title="$message" data-testid="review-error" />
        @enderror
    @endforeach

    @include('catalog-validation::review-plan.header')

    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-[13px] text-neutral" data-testid="plan-legend">
        <span class="inline-flex items-center gap-1"><span class="w-6 h-6 shrink-0 rounded border border-base-300 bg-base-100" aria-hidden="true"></span>Obligatoria</span>
        <span class="inline-flex items-center gap-1"><span class="w-6 h-6 shrink-0 rounded border border-dashed border-neutral bg-base-100" aria-hidden="true"></span>Optativa</span>
        <span class="inline-flex items-center gap-1"><span class="inline-flex w-6 h-6 shrink-0 items-center justify-center rounded border border-base-300 bg-base-200" aria-hidden="true"><x-icon name="o-minus-circle" class="w-4 h-4" /></span>Inactiva en el catálogo</span>
        <span><span class="font-mono font-semibold text-base-content">3-2-5</span> horas de teoría, de práctica y créditos</span>
        <span><span class="font-semibold text-base-content">Pide</span> seriación · <span class="font-semibold text-base-content">Correq.</span> correquisito</span>
    </div>

    @include('catalog-validation::review-plan.band-toggle', ['bands' => $openSpecialties, 'open' => true])

    <div @class(['flex flex-col gap-4', 'lg:flex-row lg:items-start' => $pending > 0])>
        <livewire:catalog-validation::components.review-plan-tray :plan-id="$plan->id" :review-id="$review->id" wire:key="review-plan-tray-{{ $plan->id }}" />

        <div class="min-w-0 flex-1 space-y-3">
            @if ($grid['semesters'] === [])
                <div class="rounded-box border border-base-300 bg-base-100 px-5 py-6 text-center" data-testid="empty-grid">
                    <p class="text-neutral">Este plan todavía no tiene semestres ni materias en su retícula.</p>
                    @if ($canEditGrid)
                        <x-button label="Agregar materia" icon="o-plus" class="btn-primary btn-sm mt-3" wire:click="openAdd(1)" spinner="openAdd(1)" data-testid="add-first-subject" />
                    @endif
                </div>
            @else
                <x-core::semester-grid.frame :layout="$layout" data-testid="plan-grid">
                    @foreach ($layout->bands as $specialtyId => $bandRow)
                        <x-core::semester-grid.band :specialty="$specialtyId" :row="$bandRow" :name="$specialtiesById[$specialtyId]['name'] ?? 'Quitada'" :subjects="$bandSubjects[$specialtyId]" wire:key="band-{{ $specialtyId }}" />
                    @endforeach

                    @foreach ($grid['semesters'] as $semester => $rows)
                        <x-core::semester-grid.semester :semester="$semester" :column="$layout->columns[$semester]" :sortable="$canEditGrid ? 'moveTile' : null" :group="$canEditGrid ? 'reticula' : null" :group-id="$semester" wire:key="semester-{{ $semester }}">
                            <x-slot:figures>{{ $commonCredits[$semester] }} cr</x-slot:figures>
                            @if ($canEditGrid && $semester <= $offeredSemesters)
                                {{-- El tooltip va a la izquierda: arriba, el del último semestre se saldría de la caja y la desplazaría. --}}
                                <x-slot:actions>
                                    <x-button
                                        icon="o-plus"
                                        class="btn-ghost btn-xs btn-square -my-1 -mr-1 shrink-0 text-neutral hover:text-base-content"
                                        tooltip-left="Agregar materia"
                                        wire:click="openAdd({{ $semester }})"
                                        aria-label="Agregar materia al semestre {{ $semester }}"
                                        data-add-semester="{{ $semester }}"
                                    />
                                </x-slot:actions>
                            @endif

                            @foreach ($rows as $row)
                                @if ($row['specialty_id'] !== null && ($loop->first || $rows[$loop->index - 1]['specialty_id'] !== $row['specialty_id']))
                                    <x-core::semester-grid.separator :specialty="$row['specialty_id']" :name="$specialtiesById[$row['specialty_id']]['name'] ?? 'Quitada'" wire:key="separator-{{ $semester }}-{{ $row['specialty_id'] }}" />
                                @endif

                                @include('academic::plan.tile', ['canEditGrid' => $canEditGrid, 'row' => $row, 'gridRow' => $layout->rows[$row['placement_id']], 'isSelected' => $selected !== null && $selected['placement_id'] === $row['placement_id'], 'onChain' => []])
                            @endforeach
                        </x-core::semester-grid.semester>
                    @endforeach
                </x-core::semester-grid.frame>
            @endif

            @include('catalog-validation::review-plan.collapsed-bands')
        </div>
    </div>

    {{--
        «Agregar materia» y la confirmación de quitar van en la página y no dentro del drawer: el drawer se desliza con
        transform y un modal dentro quedaría encerrado en él. Esc los cierra sin llegar al drawer (que lo escucha en window).
    --}}
    @if ($canEditGrid)
        <x-modal wire:model="showAdd" box-class="max-w-2xl" aria-labelledby="add-title" data-testid="add-modal" x-on:keydown.escape.stop="$wire.showAdd = false">
            @if ($showAdd && $catalog !== null)
                @include('academic::plan.add-subject')
            @endif
        </x-modal>

        <x-modal wire:model="showRemove" box-class="max-w-xl" aria-labelledby="remove-title" data-testid="remove-modal" x-on:keydown.escape.stop="$wire.showRemove = false">
            @if ($removal !== null)
                @include('academic::plan.remove-placement', ['row' => $panel])
            @endif
        </x-modal>
    @endif

    {{-- Los atributos que no son de x-drawer caen en su panel: ahí van la semántica de diálogo y el título que lo nombra. --}}
    <x-drawer wire:model.live="showDrawer" right close-on-escape class="w-screen max-w-md p-0!" role="dialog" aria-modal="true" aria-labelledby="review-plan-drawer-title" data-testid="review-plan-drawer">
        @if ($selected !== null && $showDrawer)
            @include('catalog-validation::review-plan.subject-drawer')
        @endif
    </x-drawer>
</div>
