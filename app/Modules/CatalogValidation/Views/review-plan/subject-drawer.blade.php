{{--
    El drawer de una materia en la página del plan (maqueta A, `a-plan-drawer.html`; CV22, RE10): la clave del SII y debajo
    «Nexus {clave}», el nombre y, si es de varios planes, el aviso «También en N planes. Se revisa una vez y cuenta en
    todos.» (o «Solo está en este plan.»); los datos de la materia (un formulario si `$canCorrect`, si no, texto); su lugar
    en la retícula, de solo lectura en esta tarea; y lo que pide y quién la pide (academic::plan.requisites, de solo
    lectura). Al pie «Cada cambio queda en la bitácora.» y «Guardar». Sin «Marcar revisada»: las materias se revisan con su
    plan (RE10). `$selected` es la fila de PlanGridEditorQuery con su `height`, `$selectedSubject` la materia.
--}}
@php
    [$primaryCode, $secondaryCode] = \App\Modules\Academic\Queries\SubjectAliasQuery::display($selected['code'], $selected['sii_code'] ?? null);
    $placeLabel = $selected['specialty_id'] === null ? 'Tronco común' : ($specialtiesById[$selected['specialty_id']]['name'] ?? 'Especialidad quitada');
@endphp
<div class="flex min-h-dvh flex-col" data-testid="subject-drawer">
    <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
        <div class="min-w-0 flex-1">
            <h2 id="review-plan-drawer-title" class="text-xl font-bold leading-tight">{{ $selected['name'] }}</h2>
            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                <span class="font-mono text-[15px] font-semibold">{{ $primaryCode }}</span>
                @if ($secondaryCode !== null)
                    <span class="font-mono text-sm text-neutral">Nexus {{ $secondaryCode }}</span>
                @endif
                @unless ($selected['is_active'])
                    <x-core::status-badge tone="neutral" label="Inactiva" />
                @endunless
            </p>
        </div>
        <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar el panel" />
    </header>

    <div class="flex-1 space-y-6 px-5 pt-4 pb-8">
        <p class="flex items-start gap-2 rounded-field border border-info/30 bg-info/10 px-3 py-2.5 text-sm" data-testid="also-in">
            <x-icon name="o-link" class="mt-0.5 h-4 w-4 shrink-0 text-info" aria-hidden="true" />
            @if ($alsoIn > 0)
                <span><strong>También en {{ $alsoIn }} {{ $alsoIn === 1 ? 'plan' : 'planes' }}.</strong> Se revisa una vez y cuenta en todos.</span>
            @else
                <span>Solo está en este plan.</span>
            @endif
        </p>

        @if ($editReason !== null)
            <x-alert icon="o-lock-closed" class="alert-warning alert-soft text-sm" :title="$editReason" data-testid="edit-reason" />
        @endif

        <section class="space-y-2.5" aria-labelledby="drawer-data">
            <h3 id="drawer-data" class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Datos de la materia</h3>
            @if ($canCorrect)
                <form id="review-plan-subject-form" wire:submit="saveSubject" class="space-y-3" data-testid="subject-form">
                    <x-input label="Nombre" name="name" wire:model="name" />
                    <div class="grid grid-cols-3 gap-3">
                        <x-input label="Teoría" name="theory_hours" wire:model="theory_hours" type="number" min="0" inputmode="numeric" class="font-mono" />
                        <x-input label="Práctica" name="practice_hours" wire:model="practice_hours" type="number" min="0" inputmode="numeric" class="font-mono" />
                        <x-input label="Créditos" name="credits" wire:model="credits" type="number" min="0" inputmode="numeric" class="font-mono" />
                    </div>
                    <x-select label="Tipo de materia" name="subjectKind" wire:model="subjectKind" :options="$kinds" placeholder="Sin tipo" placeholder-value="" />
                    @error('kind') <p class="text-sm text-error">{{ $message }}</p> @enderror
                    <x-toggle label="Requiere laboratorio" name="needs_lab" wire:model="needs_lab" />
                    <x-toggle label="Activa en el catálogo" name="is_active" wire:model="is_active" />
                    @error('is_active') <p class="text-sm text-error" data-testid="subject-error">{{ $message }}</p> @enderror
                </form>
            @else
                <dl class="grid grid-cols-[7rem_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-[15px]" data-testid="subject-facts">
                    <dt class="text-neutral">Horas teoría</dt><dd class="font-mono">{{ $selected['theory_hours'] }}</dd>
                    <dt class="text-neutral">Horas práctica</dt><dd class="font-mono">{{ $selected['practice_hours'] }}</dd>
                    <dt class="text-neutral">Créditos</dt><dd class="font-mono">{{ $selected['credits'] }}</dd>
                    <dt class="text-neutral">Tipo</dt><dd>{{ $selectedSubject?->kind?->label() ?? 'Sin tipo' }}</dd>
                    <dt class="text-neutral">Laboratorio</dt><dd>{{ $selectedSubject?->needs_lab ? 'Lo requiere' : 'No' }}</dd>
                    <dt class="text-neutral">Departamento</dt><dd>{{ $selected['department'] ?? '—' }}</dd>
                </dl>
            @endif
        </section>

        <section class="space-y-2.5" aria-labelledby="drawer-place" data-testid="place-section">
            <h3 id="drawer-place" class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Lugar en la retícula</h3>
            <dl class="grid grid-cols-[7rem_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-[15px]">
                <dt class="text-neutral">Semestre</dt><dd class="font-mono">{{ $selected['semester'] }}</dd>
                <dt class="text-neutral">Altura</dt><dd class="font-mono">{{ $selected['height'] }}</dd>
                <dt class="text-neutral">Tipo</dt><dd>{{ $selected['is_required'] ? 'Obligatoria' : 'Optativa' }}</dd>
                <dt class="text-neutral">Especialidad</dt><dd>{{ $placeLabel }}</dd>
            </dl>
        </section>

        <section class="space-y-2.5" data-testid="requires-section">
            <h3 class="flex items-center gap-2 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Pide <span class="font-mono tracking-normal text-base-content">{{ count($selected['requires']) }}</span></h3>
            @include('academic::plan.requisites', ['requisites' => $selected['requires'], 'empty' => 'No pide ninguna materia.'])
        </section>

        <section class="space-y-2.5" data-testid="required-by-section">
            <h3 class="flex items-center gap-2 text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">La piden <span class="font-mono tracking-normal text-base-content">{{ count($selected['required_by']) }}</span></h3>
            @include('academic::plan.requisites', ['requisites' => $selected['required_by'], 'empty' => 'Ninguna materia la pide.'])
        </section>
    </div>

    <footer class="sticky bottom-0 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-base-300 bg-base-100 py-2.5 ps-5 pe-3">
        <p class="text-sm text-neutral">Cada cambio queda en la bitácora.</p>
        @if ($canCorrect)
            <x-button label="Guardar" type="submit" form="review-plan-subject-form" icon="o-check" class="btn-primary btn-sm" spinner="saveSubject" data-testid="save-subject" />
        @endif
    </footer>
</div>
