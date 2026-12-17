{{--
    El panel «Tu validación» de «Validar la carga» del departamento (tarea 1.225; maquetas `jpd-a` y `jpd-listo`), a la derecha
    desde 1024 px y arriba en el teléfono: el estado de la validación, «N de M grupos revisados» con su barra, «Lo que falta»
    (cada renglón es un enlace que filtra la tabla), las observaciones de las coordinaciones con «Ver grupos» y «Marcar
    atendida», la línea de las validaciones de carrera y, fijo al pie, el botón de validar (secundario mientras falten grupos,
    VC-03, y primario al terminar) y «Revisar por docente». Todo sale de DepartmentLoadReview; lo recibe de la página:
    `$board`, `$missing`, `$pendingObservations`, `$resolvedObservations`, `$careerLines`, `$reviewByTeacher` y `$stamp`. VC-08 (1.228): si la carga cambió desde la validación, la insignia dice «Validada el <fecha> · cambió desde entonces» con el detalle plegado y el botón es «Validar de nuevo» primario; «Cambiaron después de revisarlos» es otro enlace de «Lo que falta».
--}}
@php($total = $board->total())
@php($reviewed = $board->reviewed())
@php($validation = $board->validation)
@php($pendingGroups = $missing['pending'])
@php($changedSince = $validation !== null && $board->changedSinceValidation())
@php($changedReviews = $board->changedCount())
@php($lines = [
    'por-revisar' => ['key' => 'pending', 'label' => 'Por revisar', 'icon' => 'o-clipboard-document-list', 'tone' => 'text-base-content'],
    'sin_docente' => ['key' => 'no_teacher', 'label' => 'Sin docente', 'icon' => 'o-user-plus', 'tone' => 'text-[color-mix(in_oklab,var(--color-warning)_85%,var(--color-base-content))]'],
    'sin_salon' => ['key' => 'no_room', 'label' => 'Sin salón', 'icon' => 'o-map-pin', 'tone' => 'text-[color-mix(in_oklab,var(--color-warning)_85%,var(--color-base-content))]'],
    'choque' => ['key' => 'clash', 'label' => 'Con choque', 'icon' => 'o-exclamation-triangle', 'tone' => 'text-error'],
])
<aside class="flex min-h-0 flex-col rounded-box border border-base-300 bg-base-100 max-lg:order-first lg:sticky lg:top-4 lg:max-h-[calc(100dvh-6rem)]" aria-label="Tu validación" data-testid="validation-panel">
    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1.5">
            <h2 class="text-base font-bold">Tu validación</h2>
            @if ($validation)
                <p @class(['flex w-full items-start gap-1.5 rounded-field px-2.5 py-1.5 text-sm', 'bg-success/10 text-success' => ! $changedSince, 'bg-warning/15 text-base-content' => $changedSince]) data-testid="validation-status" @if ($changedSince) data-changed @endif>
                    <x-icon :name="$changedSince ? 'o-arrow-path' : 'o-check-circle'" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="min-w-0"><b class="font-semibold">Validada</b> el {{ $stamp($validation->validated_at) }}@if ($changedSince) · <b class="font-semibold">cambió desde entonces</b>@endif<span class="block text-base-content/80">por {{ $validation->validator?->name ?? 'Sin nombre' }}</span></span>
                </p>
            @else
                <x-core::status-badge tone="neutral" label="Sin validar" data-testid="validation-status" />
            @endif
        </div>

        @if ($changedSince)
            <details class="text-sm" data-testid="validation-changes">
                <summary class="cursor-pointer py-1 font-medium max-md:min-h-11">Qué cambió desde la validación ({{ count($board->validationChangeLines()) }})</summary>
                <ul class="mt-1 space-y-1 text-[12.5px] text-neutral">
                    @foreach ($board->validationChangeLines() as $line)
                        <li><b class="font-mono text-base-content">{{ $line['label'] }}</b>@if ($line['details'] !== []): {{ implode(' · ', $line['details']) }}@endif</li>
                    @endforeach
                </ul>
            </details>
        @endif

        <div class="space-y-1.5" data-testid="review-progress">
            <p><b class="font-mono text-lg tabular-nums">{{ $reviewed }}</b> de <b class="font-mono text-lg tabular-nums">{{ $total }}</b> grupos revisados</p>
            <progress class="progress progress-success h-2 w-full" value="{{ $reviewed }}" max="{{ max($total, 1) }}" aria-label="Grupos revisados: {{ $reviewed }} de {{ $total }}"></progress>
        </div>

        <section class="space-y-1" aria-label="Lo que falta" data-testid="panel-missing">
            <h3 class="text-sm font-bold">Lo que falta</h3>
            <ul class="-mx-2">
                @foreach ($lines as $target => $line)
                    @php($count = $missing[$line['key']])
                    <li>
                        <button type="button" wire:click="showMissing('{{ $target }}')" data-testid="panel-missing-{{ $line['key'] }}" aria-label="{{ $line['label'] }}: {{ $count }}. Mostrar en la tabla" class="flex min-h-9 w-full items-center gap-2.5 rounded-field px-2 py-1.5 text-start text-sm hover:bg-base-200 focus-visible:outline-2 focus-visible:outline-primary max-md:min-h-11">
                            <x-icon :name="$count === 0 ? 'o-check-circle' : $line['icon']" class="h-5 w-5 shrink-0 {{ $count === 0 ? 'text-success' : $line['tone'] }}" aria-hidden="true" />
                            <span class="min-w-0 flex-1">{{ $line['label'] }}</span>
                            <span @class(['font-mono font-bold tabular-nums', 'text-neutral' => $count === 0, $line['tone'] => $count > 0])>{{ $count }}</span>
                        </button>
                    </li>
                @endforeach
                @if ($changedReviews > 0)
                    <li>
                        <button type="button" wire:click="showMissing('cambiaron')" data-testid="panel-missing-changed" aria-label="Cambiaron después de revisarlos: {{ $changedReviews }}. Mostrar en la tabla" class="flex min-h-9 w-full items-center gap-2.5 rounded-field px-2 py-1.5 text-start text-sm hover:bg-base-200 focus-visible:outline-2 focus-visible:outline-primary max-md:min-h-11">
                            <x-icon name="o-arrow-path" class="h-5 w-5 shrink-0 text-[color-mix(in_oklab,var(--color-warning)_85%,var(--color-base-content))]" aria-hidden="true" />
                            <span class="min-w-0 flex-1">Cambiaron después de revisarlos</span>
                            <span class="font-mono font-bold tabular-nums text-[color-mix(in_oklab,var(--color-warning)_85%,var(--color-base-content))]">{{ $changedReviews }}</span>
                        </button>
                    </li>
                @endif
            </ul>
        </section>

        @if ($board->observations !== [])
            <section class="space-y-2" aria-label="Observaciones de coordinación" data-testid="observations">
                <h3 class="flex flex-wrap items-center gap-2 text-sm font-bold">
                    Observaciones de coordinación
                    @if ($pendingObservations !== [])
                        <x-core::status-badge tone="warning" :label="count($pendingObservations).(count($pendingObservations) === 1 ? ' pendiente' : ' pendientes')" />
                    @endif
                </h3>
                @if ($pendingObservations === [])
                    <p class="flex items-start gap-1.5 text-sm text-neutral"><x-icon name="o-check-circle" class="mt-0.5 h-4 w-4 shrink-0 text-success" aria-hidden="true" />Sin observaciones pendientes: {{ count($resolvedObservations) === 1 ? 'la de coordinación ya se atendió' : 'las '.count($resolvedObservations).' de coordinación ya se atendieron' }}.</p>
                @endif
                <ul class="space-y-2">
                    @foreach ($pendingObservations as $observation)
                        <li class="rounded-field border border-base-300 p-2.5 text-sm" wire:key="obs-{{ $observation->id }}" data-observation="{{ $observation->id }}">
                            <div class="flex flex-wrap items-baseline gap-x-2"><b class="font-mono text-xs">{{ $observation->career?->code }}</b><span class="text-xs text-neutral">{{ $stamp($observation->created_at) }}</span></div>
                            <div class="mt-0.5"><b>{{ $observation->subject?->name }}</b> <span class="font-mono text-xs text-neutral">{{ $observation->subject?->code }}</span></div>
                            <p class="mt-0.5"><b>{{ $observation->kind->label() }}.</b>@if ($observation->quantity) <span class="font-mono tabular-nums">{{ $observation->quantity }}</span>@endif @if ($observation->note) {{ $observation->note }} @endif</p>
                            <div class="-ms-2 mt-1 flex flex-wrap gap-x-1">
                                @if ($observation->kind !== \App\Modules\Staffing\Enums\LoadObservationKind::MissingSubject)
                                    <button type="button" class="btn btn-ghost btn-xs max-md:h-11" wire:click="showSubject('{{ $observation->subject?->code }}')" data-testid="see-groups">Ver grupos</button>
                                @endif
                                <button type="button" class="btn btn-ghost btn-xs max-md:h-11" wire:click="openResolve('{{ $observation->id }}')" data-testid="resolve-observation">Marcar atendida</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($resolvedObservations !== [])
                    <details class="text-sm" data-testid="resolved-observations">
                        <summary class="cursor-pointer py-1 text-neutral max-md:min-h-11">Atendidas ({{ count($resolvedObservations) }})</summary>
                        <ul class="mt-1 space-y-1.5">
                            @foreach ($resolvedObservations as $observation)
                                <li class="text-xs text-neutral" wire:key="obs-{{ $observation->id }}" data-observation="{{ $observation->id }}">
                                    <b class="text-base-content">{{ $observation->subject?->name }}</b> ({{ $observation->career?->code }}) · {{ $observation->kind->label() }}. Atendida por {{ $observation->resolver?->name ?? 'el departamento' }} · {{ $stamp($observation->resolved_at) }}@if ($observation->resolution_note) · {{ $observation->resolution_note }}@endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endif

        @if ($careerLines !== [])
            @php($ownLines = array_intersect_key($careerLines, array_flip($board->ownCareerCodes)))
            @php($otherLines = array_diff_key($careerLines, $ownLines))
            <div class="space-y-1.5 text-[12.5px] leading-relaxed text-neutral" data-testid="career-validations">
                @if ($ownLines !== [])
                    <p>
                        @foreach ($ownLines as $code => $careerValidation)
                            {{ $loop->first ? '' : ' · ' }}<b class="text-base-content">{{ $code }}</b> {{ $careerValidation ? 'validó el '.$stamp($careerValidation->validated_at) : 'sin validar' }}
                        @endforeach
                    </p>
                @endif
                @if ($otherLines !== [])
                    @php($otherValidated = count(array_filter($otherLines)))
                    <details data-testid="other-career-validations">
                        <summary class="cursor-pointer max-md:min-h-11">Otras {{ count($otherLines) }} {{ count($otherLines) === 1 ? 'carrera' : 'carreras' }}: {{ $otherValidated === 0 ? 'ninguna validó' : $otherValidated.($otherValidated === 1 ? ' validó' : ' validaron') }}</summary>
                        <p class="mt-1">
                            @foreach ($otherLines as $code => $careerValidation)
                                {{ $loop->first ? '' : ' · ' }}<b class="text-base-content">{{ $code }}</b> {{ $careerValidation ? 'validó el '.$stamp($careerValidation->validated_at) : 'sin validar' }}
                            @endforeach
                        </p>
                    </details>
                @endif
            </div>
        @endif
    </div>

    <div class="shrink-0 space-y-2.5 border-t border-base-300 p-4">
        @if ($pendingGroups > 0)
            <x-button :label="'Validar con '.$pendingGroups.' sin revisar…'" class="btn-outline w-full whitespace-nowrap px-2 max-md:h-11" wire:click="confirmValidate" spinner="confirmValidate" data-testid="validate" />
        @else
            <x-button :label="$validation ? 'Validar de nuevo' : 'Validar la carga'" icon="o-check" class="btn-primary w-full max-md:h-11" wire:click="confirmValidate" spinner="confirmValidate" data-testid="validate" />
            @if (! $changedSince)
                <p class="text-sm text-neutral" data-testid="validate-note">Todo revisado. Si después cambia algo, la validación se queda y se te dice qué cambió.</p>
            @endif
        @endif
        @if ($changedSince)
            <p class="text-sm text-neutral" data-testid="validate-note">La validación del {{ $validation->validated_at->timezone('America/Ciudad_Juarez')->locale('es')->isoFormat('D MMM') }} sigue vigente; vuelve a validar si estás de acuerdo con lo que cambió.</p>
        @endif
        @if ($reviewByTeacher)
            <a href="{{ $reviewByTeacher }}" wire:navigate class="flex min-h-9 items-center justify-center gap-1.5 text-sm font-semibold underline underline-offset-4 max-md:min-h-11" data-testid="review-by-teacher">Revisar por docente <x-icon name="o-arrow-right" class="h-4 w-4" aria-hidden="true" /></a>
        @endif
    </div>
</aside>
