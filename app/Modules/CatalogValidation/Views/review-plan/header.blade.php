{{--
    El encabezado del plan en la revisión (maqueta A): el nombre de la carrera como título, la clave del plan y sus
    insignias (tipo: vigente, especialidad o histórico; y obligatorio u opcional, RE2), «N alumnos activos» y los datos del
    plan en un renglón: vigencia, créditos, semestres, carga, materias y por colocar. A la derecha, quién y cuándo lo
    marcó revisado o «Por revisar», y «Marcar plan revisado» (RE5: deshabilitado con su motivo si tiene materias por
    colocar, y solo para quien valida). Sin avance por materia (RE10).
--}}
@php
    $from = $plan->valid_from?->translatedFormat('j M Y');
    $until = $plan->valid_until?->translatedFormat('j M Y');
    $validity = ($from ?? 'sin inicio').' – '.($until ?? 'sin término');
    $load = $plan->min_load !== null || $plan->max_load !== null ? ($plan->min_load ?? '—').'-'.($plan->max_load ?? '—') : '—';
@endphp
<div class="flex flex-wrap items-start justify-between gap-x-8 gap-y-4" data-testid="plan-header">
    <div class="min-w-0">
        <h1 class="text-[1.625rem] font-bold leading-tight md:text-3xl">{{ $plan->career?->name }}</h1>
        <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1.5">
            <span class="font-mono text-xl font-semibold tabular-nums" data-testid="plan-code">{{ $plan->code }}</span>
            <x-core::status-badge :tone="$standing->tone()" :label="$standing->label()" data-testid="plan-standing" />
            <x-core::status-badge :tone="$required ? 'info' : 'neutral'" :icon="$required ? 'o-user-group' : null" :label="$required ? 'Obligatorio' : 'Opcional'" data-testid="plan-required" />
            @unless ($plan->is_active)
                <x-core::status-badge tone="neutral" label="Inactivo" />
            @endunless
            <span class="text-neutral" data-testid="plan-students">{{ $activeStudents }} {{ $activeStudents === 1 ? 'alumno activo' : 'alumnos activos' }}</span>
        </p>
        <p class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-neutral" data-testid="plan-facts">
            <span class="font-medium text-base-content">{{ $validity }}</span>
            <span><span class="font-mono font-medium text-base-content">{{ $plan->total_credits ?? '—' }}</span> créditos</span>
            <span><span class="font-mono font-medium text-base-content">{{ $plan->semesters_count ?? '—' }}</span> semestres</span>
            <span>carga <span class="font-mono font-medium text-base-content">{{ $load }}</span></span>
            <span><span class="font-mono font-medium text-base-content">{{ $subjectsCount }}</span> {{ $subjectsCount === 1 ? 'materia' : 'materias' }}</span>
            <span @class(['text-warning' => $pending > 0])><span class="font-mono font-medium">{{ $pending }}</span> por colocar</span>
        </p>
    </div>

    <div class="flex min-w-0 flex-col gap-2 max-md:w-full md:items-end" data-testid="plan-mark">
        @if ($mark !== null)
            <p class="flex items-center gap-1.5 text-sm" title="{{ $mark['long'] }}" data-testid="plan-marked">
                <x-icon name="o-check-circle" class="h-4 w-4 text-success" aria-hidden="true" />
                <span>Revisado por <span class="font-medium">{{ $mark['short'] }}</span></span>
            </p>
        @else
            <p class="flex items-center gap-1.5 text-sm text-neutral" data-testid="plan-unmarked">
                <x-icon name="o-minus-circle" class="h-4 w-4 text-warning" aria-hidden="true" />Por revisar
            </p>
        @endif

        @if ($canMark)
            @if ($mark !== null)
                <x-button label="Quitar la marca" icon="o-arrow-uturn-left" class="btn-ghost btn-sm max-md:w-full" wire:click="unmarkPlan" spinner="unmarkPlan" :disabled="$review->status === \App\Modules\CatalogValidation\Enums\ReviewStatus::Validated" data-testid="unmark-plan" />
            @else
                <x-button label="Marcar plan revisado" icon="o-check" class="btn-primary btn-sm max-md:w-full" wire:click="markPlan" spinner="markPlan" :disabled="$markReason !== null" data-testid="mark-plan" />
                @if ($markReason !== null)
                    <p class="max-w-sm text-sm text-neutral md:text-right" data-testid="mark-reason">{{ $markReason }}</p>
                @endif
            @endif
        @endif
    </div>
</div>
