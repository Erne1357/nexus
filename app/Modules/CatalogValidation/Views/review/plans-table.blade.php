{{--
    La tabla de planes de la revisión (CV21, mockup a-lista; sin «Avance de revisión»: no hay marca por materia, RE10):
    agrupada por nombre de carrera, con lo obligatorio primero (RE2). Por plan: clave y tipo (vigente, especialidad,
    histórico), Obligatorio u Opcional con sus alumnos activos, vigencia («2 ago 2010 – sin término» o «Sin fechas en el
    SII»), créditos, semestres y carga (desde 1600 px; debajo, en el drawer), materias, por colocar como insignia de
    advertencia, la columna Revisión y las acciones. Con materias por colocar, «Marcar revisado» va deshabilitado con su
    motivo (RE5) y el plan no se elige para marcarlo en lote. «Revisar retícula» lleva a la página del plan (1.166).
    Debajo de 768 px la lista genérica pone renglones apilados. `$page`, `$planRows`, `$planUrls`, `$marks`, `$current`,
    `$canMark` y `$flagMap` son de review.php y de list.blade.php.
--}}
<div class="overflow-x-auto max-md:hidden">
    <table class="table [&_td]:px-3 [&_td]:py-2.5 [&_th]:px-3" data-testid="review-table">
        <thead class="bg-secondary/40 text-[11.5px] font-medium uppercase tracking-[0.09em] text-secondary-muted">
            <tr>
                @if ($canMark)
                    <th class="w-1">
                        @if ($pagePending > 0)
                            <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir los {{ $pagePending }} por revisar de esta página" data-testid="select-page"
                                x-bind:checked="allPageChosen()" x-on:change="choosePage($el.checked)">
                        @endif
                    </th>
                @endif
                <th class="min-w-40">Plan</th>
                <th>Obligatorio</th>
                <th>Vigencia</th>
                <th class="text-end max-[1599px]:hidden">Créd.</th>
                <th class="text-end max-[1599px]:hidden">Sem.</th>
                <th class="max-[1599px]:hidden">Carga</th>
                <th class="text-end">Materias</th>
                <th class="text-end">Por colocar</th>
                <th>Revisión</th>
                <th class="w-1"><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @php($previousCareer = null)
            @foreach ($page as $record)
                @php($plan = $planRows[$record->id])
                @php($isReviewed = isset($marks[$record->id]))
                {{-- RE12: se elige y se marca un plan exigido (con alumnos activos), esté activo o no. --}}
                @php($canPick = $canMark && $plan['required'] && ! $isReviewed && $plan['pending'] === 0)
                @if ($record->career_id !== $previousCareer)
                    @php($previousCareer = $record->career_id)
                    @php($groupSize = $planGroups[$record->career_id] ?? 1)
                    <tr class="border-base-300 bg-base-200/50" wire:key="career-{{ $record->career_id }}-{{ $record->id }}" data-testid="plans-group-{{ $record->career?->code }}">
                        <td colspan="{{ $canMark ? 11 : 10 }}" class="text-sm">
                            <span class="font-semibold">{{ $record->career?->name }}</span>
                            <span class="ms-1 font-mono text-[12.5px] text-neutral">{{ $record->career?->code }}</span>
                            <span class="ms-1 text-[12.5px] text-neutral">{{ $groupSize === 1 ? '1 plan' : $groupSize.' planes' }}</span>
                        </td>
                    </tr>
                @endif
                <tr
                    wire:key="row-{{ $record->id }}"
                    data-row="{{ $record->id }}"
                    @if ($canPick) data-pending @endif
                    tabindex="-1"
                    aria-label="{{ $record->code }} · {{ $record->name }}"
                    x-bind:class="isSelected('{{ $record->id }}') && 'bg-primary/5'"
                    @class(['border-base-300 outline-primary focus-visible:outline-2 focus-visible:-outline-offset-2', 'text-neutral' => ! $record->is_active])
                >
                    @if ($canMark)
                        <td class="w-1">
                            @if ($canPick)
                                <input type="checkbox" class="checkbox checkbox-sm" aria-label="Elegir {{ $record->code }}" data-testid="select-{{ $record->code }}"
                                    x-bind:checked="isSelected('{{ $record->id }}')" x-on:change="toggle('{{ $record->id }}')">
                            @endif
                        </td>
                    @endif
                    <td>
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span @class(['whitespace-nowrap font-mono text-[15px] tabular-nums', 'font-semibold' => $record->is_active])>{{ $record->code }}</span>
                            <x-core::status-badge :tone="$plan['standing']->tone()" :label="$plan['standing']->label()" />
                            @unless ($record->is_active)
                                <x-core::status-badge tone="neutral" label="Inactivo" />
                            @endunless
                            @if (! empty($flagMap[$record->id]))
                                @include('catalog-validation::review.flag-badge', ['flags' => $flagMap[$record->id]])
                            @endif
                        </div>
                        @if ($planUrls[$record->id] ?? null)
                            <a href="{{ $planUrls[$record->id] }}" wire:navigate class="link link-primary mt-1 inline-flex items-center gap-1 text-[13px] font-medium" data-testid="plan-grid-{{ $record->code }}">Revisar retícula<x-icon name="o-arrow-right" class="h-3.5 w-3.5" aria-hidden="true" /></a>
                        @endif
                    </td>
                    <td data-testid="plan-required-{{ $record->code }}">
                        <span class="block text-sm {{ $plan['required'] ? 'font-medium' : 'text-neutral' }}">{{ $plan['required'] ? 'Obligatorio' : 'Opcional' }}</span>
                        <span class="block font-mono text-[12.5px] tabular-nums text-neutral" data-testid="plan-students-{{ $record->code }}">{{ number_format($plan['active_students'], 0, '.', ' ') }} {{ $plan['active_students'] === 1 ? 'alumno' : 'alumnos' }}</span>
                    </td>
                    <td class="text-sm min-[1600px]:whitespace-nowrap" data-testid="plan-validity-{{ $record->code }}">
                        @if ($record->valid_from === null && $record->valid_until === null)
                            <span class="text-neutral">Sin fechas en el SII</span>
                        @else
                            {{ $record->valid_from?->translatedFormat('j M Y') ?? '—' }} – {{ $record->valid_until?->translatedFormat('j M Y') ?? 'sin término' }}
                        @endif
                    </td>
                    <td class="text-end max-[1599px]:hidden"><span class="font-mono tabular-nums">{{ $record->total_credits ?? '—' }}</span></td>
                    <td class="text-end max-[1599px]:hidden"><span class="font-mono tabular-nums">{{ $record->semesters_count ?? '—' }}</span></td>
                    <td class="max-[1599px]:hidden"><span class="font-mono tabular-nums">{{ $record->min_load !== null || $record->max_load !== null ? ($record->min_load ?? '—').'–'.($record->max_load ?? '—') : '—' }}</span></td>
                    <td class="text-end"><span class="font-mono tabular-nums">{{ $plan['subjects'] }}</span></td>
                    <td class="text-end" data-testid="plan-pending-{{ $record->code }}">
                        @if ($plan['pending'] > 0)
                            <span class="badge badge-sm badge-warning badge-soft gap-1 font-mono tabular-nums"><x-icon name="o-clock" class="h-3.5 w-3.5" aria-hidden="true" />{{ $plan['pending'] }}</span>
                        @else
                            <span class="text-neutral" aria-label="Ninguna por colocar">—</span>
                        @endif
                    </td>
                    <td class="w-1 whitespace-nowrap">
                        @include('catalog-validation::review.review-cell', ['record' => $record, 'inTable' => true])
                    </td>
                    <td class="w-1">
                        <div class="flex items-center justify-end gap-1 whitespace-nowrap">
                            @include('catalog-validation::review.row-actions', ['record' => $record, 'inTable' => true, 'compactEdit' => true])
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
