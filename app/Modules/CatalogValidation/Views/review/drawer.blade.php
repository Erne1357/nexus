{{--
    El drawer de un registro de la lista (catalog-validation::review.list): como el panel de la retícula del plan,
    a la derecha y a pantalla completa en celular. Encabezado con la clave, el estado y el nombre; «Datos» con lo que
    ata el registro (clave, departamento, carrera; CV-S3) como texto, nunca como campos deshabilitados, y los
    campos que el jefe corrige (CV1, CV2: en un salón, también el edificio, en un select agrupado por campus; el campus
    sigue al edificio y, si cambia, lo dice, CV-S10); «Estado»; y «Observaciones» del registro con «Marcar como resuelta»
    y el formulario para poner una (CV4). El encabezado dice si ya está revisado (CV7) y el pie, que al guardar queda
    revisado. De un docente, el jefe corrige aquí casi todo (CV17): nombre, grado, correos, fecha de ingreso y plazas, no
    el RFC; sin permiso, solo se leen sus datos, su correo institucional (se captura en el recuadro de su fila, AC-06) y
    su ficha.

    `$card` es el de la revisión (review.php) y `$editing`, el registro con sus observaciones, lo bloqueado, sus datos
    en texto y si se corrige (`canEdit`, `editReason`). Sin permiso para corregir, los datos van como lista de texto
    legible, con las observaciones primero y el motivo una sola vez, en la alerta; `close()` es del x-drawer.
--}}
@php($review = $card['review'])
@php($record = $editing['record'])
@php($catalog = $review->catalog)
@php($isTeacher = $catalog === \App\Modules\CatalogValidation\Enums\Catalog::Teachers)
@php($locked = ! $editing['canEdit'])
@php($isCareer = $catalog === \App\Modules\CatalogValidation\Enums\Catalog::Careers)
@php($isPlan = $catalog === \App\Modules\CatalogValidation\Enums\Catalog::StudyPlans)
<div class="flex min-h-dvh flex-col" data-testid="record-panel">
    <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                @if ($catalog === \App\Modules\CatalogValidation\Enums\Catalog::Subjects && isset($subjectCodes[$record->id]))
                    {{-- Meta 8: la clave del SII es la principal; la de Nexus va chica. --}}
                    <span class="font-mono text-[15px] font-semibold" data-testid="drawer-subject-code">{{ $subjectCodes[$record->id]['primary'] }}</span>
                    @if ($subjectCodes[$record->id]['secondary'] !== null)
                        <span class="font-mono text-[12.5px] text-neutral">Nexus {{ $subjectCodes[$record->id]['secondary'] }}</span>
                    @endif
                @else
                    <span class="font-mono text-[15px] font-semibold">{{ $record->code ?? $record->rfc }}</span>
                @endif
                <x-core::status-badge :tone="$record->is_active ? 'success' : 'neutral'" :label="$isTeacher ? $record->statusLabel() : ($record->is_active ? 'Activo' : 'Inactivo')" />
                @if ($editing['mark'] !== null)
                    <x-core::status-badge tone="success" label="Revisado" :title="$editing['mark']['long']" />
                @else
                    <x-core::status-badge tone="draft" icon="o-clock" label="Por revisar" />
                @endif
            </div>
            <h2 id="review-drawer-title" class="mt-0.5 text-xl font-bold leading-tight">{{ $record->name }}</h2>
            <p class="mt-1 text-sm text-neutral">{{ $catalog->label() }} · {{ $term->name }} <span class="font-mono">{{ $term->code }}</span></p>
        </div>
        <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar el panel" />
    </header>

    <div class="flex-1 space-y-6 px-5 pt-4 pb-8">
        @foreach (['status', 'record'] as $key)
            @error($key)
                <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft text-sm" :title="$message" />
            @enderror
        @endforeach

        @if ($locked && $editing['editReason'] !== null)
            <x-alert icon="o-lock-closed" class="alert-soft text-sm" :title="$editing['editReason']" data-testid="read-only-reason" />
        @endif

        @if ($locked)
            @include('catalog-validation::review.drawer-flags')
        @endif

        @if ($isCareer || $isPlan)
            {{-- CV20: el estado de la carrera o del plan va arriba, como botón que abre el modal con lo que pasa al cambiarlo. --}}
            <section class="space-y-2.5" aria-labelledby="drawer-state">
                <h3 id="drawer-state" class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Estado</h3>
                @if ($card['canToggle'])
                    <div class="flex items-center justify-between gap-3">
                        <span class="flex items-center gap-2 text-sm font-semibold"><span @class(['inline-block h-2.5 w-2.5 rounded-full', 'bg-success' => $record->is_active, 'bg-neutral' => ! $record->is_active])></span>{{ $isPlan ? ($record->is_active ? 'Activo' : 'Inactivo') : ($record->is_active ? 'Activa' : 'Inactiva') }}</span>
                        <x-button :label="$record->is_active ? 'Desactivar' : 'Activar'" :icon="$record->is_active ? 'o-pause-circle' : 'o-play-circle'" class="btn-sm btn-outline" wire:click="askActive('{{ $record->id }}')" spinner="askActive" data-testid="drawer-toggle-active" />
                    </div>
                    <p class="text-xs text-neutral">Se desactiva, nunca se borra. {{ $isPlan ? 'Desactivarlo' : 'Desactivarla' }} solo cierra el nuevo ingreso.</p>
                @else
                    <p class="text-sm"><span class="text-neutral">{{ $isPlan ? 'Activo' : 'Activa' }} en el catálogo</span> <span class="font-semibold">{{ $record->is_active ? 'Sí' : 'No' }}</span></p>
                    @if ($card['toggleReason'] !== null)
                        <p class="text-xs text-neutral">{{ $card['toggleReason'] }}</p>
                    @endif
                @endif
            </section>
        @endif

        <section class="space-y-3" aria-labelledby="drawer-data">
            <h3 id="drawer-data" class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Datos</h3>

            @php($facts = [...array_map(fn (array $field): array => ['mono' => false, ...$field], $editing['locked']), ...($locked || $isCareer || $isPlan ? array_values(array_filter($editing['facts'], fn (array $fact): bool => $locked || ! ($fact['form'] ?? false))) : [])])
            @if ($isCareer)
                @include('catalog-validation::review.career-facts', ['facts' => $facts, 'career' => $editing['career'], 'part' => 'facts'])
            @else
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-5 gap-y-2 text-sm" data-testid="record-facts">
                @foreach ($facts as $fact)
                    <dt class="text-neutral">{{ $fact['label'] }}</dt>
                    <dd @class(['min-w-0 break-words text-base-content', 'font-mono tabular-nums' => $fact['mono']])>{{ $fact['value'] ?? '—' }}</dd>
                @endforeach
            </dl>
            @endif

            @if ($isTeacher && $locked)
                <p class="text-sm"><span class="text-neutral">Correo institucional</span> <span class="font-mono">{{ $record->institutional_email ?? 'Sin correo institucional' }}</span></p>
                <p class="text-sm"><a href="{{ route('faculty.teachers.show', ['teacher' => $record->id, ...\App\Modules\Core\Support\ValidationReturn::params($review->owner_id, $review->catalog->value)]) }}" wire:navigate class="font-medium text-primary underline underline-offset-4" data-testid="teacher-record-link">Abrir la ficha de {{ $record->name }}</a></p>
            @elseif (! $locked)
                <form id="review-record-form" wire:submit="save" class="space-y-3">
                    <x-input label="Nombre" name="name" wire:model="name" />

                    @if ($isTeacher)
                        {{-- CV17: «Corregir docente». El RFC va arriba, como texto: no se cambia. --}}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <x-select label="Grado" name="degree" wire:model="degree" :options="$degrees" placeholder="Sin grado" placeholder-value="" />
                            <x-input label="Fecha de ingreso" name="hired_on" wire:model="hired_on" type="date" />
                            <x-input label="Correo personal" name="email" wire:model="email" type="text" inputmode="email" autocomplete="off" spellcheck="false" />
                            @if ($editing['canInstitutionalEmail'] ?? false)
                                <x-input label="Correo institucional" name="institutional_email" wire:model="institutional_email" type="text" inputmode="email" autocomplete="off" spellcheck="false" placeholder="usuario" :suffix="'@'.$emailDomain" />
                            @else
                                <p class="self-end pb-2 text-sm"><span class="text-neutral">Correo institucional</span> <span class="font-mono">{{ $record->institutional_email ?? 'Sin correo institucional' }}</span></p>
                            @endif
                        </div>

                        <div class="space-y-3 border-t border-base-300 pt-4" data-testid="teacher-positions">
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Plazas</h4>
                                @if ($editing['canAddPosition'] ?? false)
                                    <x-button label="Agregar plaza" icon="o-plus" class="btn-sm btn-ghost" wire:click="addPositionRow" data-testid="add-position" />
                                @endif
                            </div>
                            @error('position') <p class="text-sm text-error">{{ $message }}</p> @enderror
                            @forelse ($positions as $i => $position)
                                <fieldset @disabled(! ($editing['canPositions'] ?? false)) wire:key="position-{{ $position['id'] !== '' ? $position['id'] : 'new-'.$i }}" class="space-y-2 rounded-field border border-base-300 p-3" data-testid="position-row">
                                    <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-3">
                                        <x-select label="Tipo" wire:model.live="positions.{{ $i }}.kind" :options="$positionKinds" />
                                        <x-input label="Horas" wire:model="positions.{{ $i }}.base_hours" type="number" min="0" inputmode="numeric" class="font-mono" />
                                    </div>
                                    {{-- Categoría (PL-01, CV17): el nombre legible; la clave del catálogo se guarda sin mostrarse. Solo carrera y asignatura la tienen. --}}
                                    @if ($categoryOptions[$i] ?? [])
                                        <x-select label="Categoría" wire:model="positions.{{ $i }}.category" :options="$categoryOptions[$i]" :placeholder="$position['kind'] === 'asignatura' ? 'Sin categoría' : 'Sin categoría (se mide como titular)'" placeholder-value="" hint="Define las horas frente a grupo" data-testid="position-category" />
                                    @endif
                                    <div class="grid grid-cols-2 gap-3">
                                        <x-input label="Vigente desde" wire:model="positions.{{ $i }}.valid_from" type="date" />
                                        <x-input label="Hasta" wire:model="positions.{{ $i }}.valid_to" type="date" hint="Vacío: sin fin" />
                                    </div>
                                    @if ($editing['canPositions'] ?? false)
                                        <div class="flex justify-end gap-2">
                                            @if ($position['id'] === '')
                                                <x-button label="Quitar" icon="o-x-mark" class="btn-xs btn-ghost" wire:click="discardPositionRow({{ $i }})" />
                                            @elseif ($position['valid_to'] === '')
                                                <x-button label="Cerrar plaza" icon="o-lock-closed" class="btn-xs btn-ghost" wire:click="closePositionRow({{ $i }})" data-testid="close-position" />
                                            @endif
                                        </div>
                                    @endif
                                </fieldset>
                            @empty
                                <p class="text-sm text-neutral">Sin plazas registradas.</p>
                            @endforelse

                            {{-- CV26: quien no agrega plazas pide la que falta. --}}
                            @if ($card['canFlag'] && ! ($editing['canAddPosition'] ?? false))
                                <div class="space-y-2 border-t border-dashed border-base-300 pt-3">
                                    <x-textarea label="¿Falta una plaza?" wire:model="positionRequest" rows="2" maxlength="1000" hint="Tipo, horas, categoría y desde cuándo" />
                                    <x-button label="Solicitar plaza" icon="o-paper-airplane" class="btn-outline btn-sm" wire:click="requestPosition" spinner="requestPosition" data-testid="request-position" />
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($isCareer)
                        <x-select label="Nivel" name="level" wire:model="level" :options="$levelFilters" placeholder="Sin nivel" placeholder-value="" />
                    @elseif ($catalog === \App\Modules\CatalogValidation\Enums\Catalog::Subjects)
                        <div class="grid grid-cols-3 gap-3">
                            <x-input label="Teoría" name="theory_hours" wire:model="theory_hours" type="number" min="0" inputmode="numeric" class="font-mono" />
                            <x-input label="Práctica" name="practice_hours" wire:model="practice_hours" type="number" min="0" inputmode="numeric" class="font-mono" />
                            <x-input label="Créditos" name="credits" wire:model="credits" type="number" min="0" inputmode="numeric" class="font-mono" />
                        </div>
                        <x-select label="Tipo de materia" name="kind" wire:model="kind" :options="$kinds" placeholder="Sin tipo" placeholder-value="" />
                        <x-toggle label="Requiere laboratorio" name="needs_lab" wire:model="needs_lab" />
                    @elseif ($catalog === \App\Modules\CatalogValidation\Enums\Catalog::StudyPlans)
                        <div class="grid grid-cols-2 gap-3">
                            <x-input label="Versión" name="version" wire:model="version" />
                            <x-input label="Vigente desde" name="valid_from" wire:model="valid_from" type="date" />
                            <x-input label="Semestres" name="semesters_count" wire:model="semesters_count" type="number" min="1" inputmode="numeric" class="font-mono" />
                            <x-input label="Créditos" name="total_credits" wire:model="total_credits" type="number" min="0" inputmode="numeric" class="font-mono" />
                            <x-input label="Termina" name="valid_until" wire:model="valid_until" type="date" hint="Vacío: sin término" />
                            <span class="hidden sm:block"></span>
                            <x-input label="Carga mínima" name="min_load" wire:model="min_load" type="number" min="0" inputmode="numeric" class="font-mono" />
                            <x-input label="Carga máxima" name="max_load" wire:model="max_load" type="number" min="0" inputmode="numeric" class="font-mono" />
                        </div>
                    @elseif ($catalog === \App\Modules\CatalogValidation\Enums\Catalog::Rooms)
                        <fieldset class="fieldset py-0">
                            <label for="room-building" class="fieldset-legend mb-0.5 pt-0 text-sm font-semibold">Edificio</label>
                            <select id="room-building" name="building_id" wire:model.live="building_id" class="select w-full max-md:h-11" data-testid="room-building">
                                @foreach ($buildingGroups as $group)
                                    <optgroup label="{{ $group['code'] }} · {{ $group['name'] }}">
                                        @foreach ($group['buildings'] as $building)
                                            <option value="{{ $building['id'] }}">{{ $group['code'] }} · {{ $building['name'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            @error('building_id') <p class="text-sm text-error">{{ $message }}</p> @enderror
                        </fieldset>
                        @if ($buildingCampus !== null)
                            <p class="text-sm" data-testid="room-campus"><span class="text-neutral">Campus</span> <b class="font-mono">{{ $buildingCampus['code'] }}</b> {{ $buildingCampus['name'] }} <span class="text-neutral">· lo da el edificio</span></p>
                            @if ($buildingCampus['id'] !== $record->campus_id)
                                <p class="flex items-start gap-2 rounded-field border border-info/30 bg-info/10 px-3 py-2 text-sm" data-testid="room-moves">
                                    <x-icon name="o-map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-info" aria-hidden="true" />
                                    <span>Pasa de <b>{{ $record->campus?->code }} {{ $record->campus?->name }}</b> a <b>{{ $buildingCampus['code'] }} {{ $buildingCampus['name'] }}</b> con el edificio.</span>
                                </p>
                            @endif
                        @endif
                        <div class="grid grid-cols-2 gap-3">
                            <x-select label="Tipo de salón" name="type" wire:model="type" :options="$roomTypes" />
                            <x-input label="Capacidad" name="capacity" wire:model="capacity" type="number" min="1" inputmode="numeric" class="font-mono" />
                        </div>
                        <x-input label="Características" name="features" wire:model="features" hint="Separadas por comas" />
                    @endif
                </form>
            @endif

            @if ($isCareer)
                @include('catalog-validation::review.career-facts', ['facts' => $facts, 'career' => $editing['career'], 'part' => 'plans'])
            @endif
        </section>

        @if (! $isTeacher && ! $locked && ! $isCareer && ! $isPlan)
            <section class="space-y-2.5" aria-labelledby="drawer-state">
                <h3 id="drawer-state" class="text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral">Estado</h3>
                @if ($card['canToggle'])
                    <x-toggle label="Activo en el catálogo" name="is_active" wire:model="is_active" form="review-record-form" />
                @else
                    <p class="text-sm"><span class="text-neutral">Activo en el catálogo</span> <span class="font-semibold">{{ $record->is_active ? 'Sí' : 'No' }}</span></p>
                    @if ($card['toggleReason'] !== null)
                        <p class="text-xs text-neutral">{{ $card['toggleReason'] }}</p>
                    @endif
                @endif
                @error('is_active') <p class="text-sm text-error">{{ $message }}</p> @enderror
            </section>
        @endif

        @unless ($locked)
            @include('catalog-validation::review.drawer-flags')
        @endunless
    </div>

    @php($saves = $editing['canEdit'])
    <footer class="sticky bottom-0 flex flex-wrap items-center justify-end gap-x-3 gap-y-2 border-t border-base-300 bg-base-100 px-5 py-3">
        @if ($saves)
            <p class="flex items-center gap-1.5 text-xs text-neutral"><x-icon name="o-pencil" class="h-3.5 w-3.5" aria-hidden="true" />{{ $isPlan && ($editing['plan']['pending'] ?? 0) > 0 ? 'Tiene materias por colocar: al guardar, queda por revisar.' : 'Al guardar, queda revisado.' }}</p>
        @endif
        <div class="flex gap-2">
            <x-button label="{{ $saves ? 'Cancelar' : 'Cerrar' }}" @click="close()" />
            @if ($saves)
                <x-button label="Guardar" type="submit" form="review-record-form" icon="o-check" class="btn-primary" spinner="save" data-testid="save-record" />
            @endif
        </div>
    </footer>
</div>
