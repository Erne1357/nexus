{{--
    La revisión de una subida en el drawer: en qué va si la cola la trabaja, por qué falló, sus errores, la confirmación si quita de
    más, qué cambia en los alumnos y en el kárdex y los avisos. Por aplicar, el pie lleva «Descartar» y «Aplicar».
--}}
@php
    $summary = $upload->summary;
    $blocked = $errorsFound !== [];
    $mustConfirm = $pending && ! $blocked && $summary['needs_confirmation'];
    $studentChanges = ['added' => 'Alumnos nuevos', 'status' => 'Cambian de estatus', 'semester' => 'Cambian de semestre', 'specialty' => 'Cambian de especialidad', 'plan' => 'Cambian de plan', 'campus' => 'Cambian de campus', 'name' => 'Cambia su nombre'];
    $kardexChanges = ['approved' => 'De cursando a aprobada', 'failed' => 'De cursando a reprobada', 'added' => 'Calificaciones nuevas', 'changed' => 'Calificaciones que cambian, en total', 'removed' => 'Calificaciones que el SII ya no trae', 'ungraded' => 'Materias sin calificación'];
@endphp
<div class="flex h-dvh flex-col">
    <x-core::drawer-header id="students-panel-title" :title="'Subida del '.$upload->created_at->translatedFormat('j \d\e F, G:i')" :subtitle="implode(', ', $upload->fileNames())" />

    <div class="flex-1 space-y-5 overflow-y-auto bg-base-200 px-5 py-4">
        @if ($upload->status->inProgress())
            <div class="flex items-center gap-3 rounded-box border border-base-300 bg-base-100 px-4 py-5" role="status" data-testid="working">
                <span class="loading loading-spinner text-primary" aria-hidden="true"></span>
                <p class="font-semibold">{{ $upload->status === \App\Modules\Imports\Enums\StudentUploadStatus::Reviewing ? 'Revisando los archivos' : 'Aplicando los cambios' }}</p>
            </div>
        @elseif (! $pending)
            <div>@include('imports::sii-students.status')</div>
        @endif

        @if (filled($upload->failure))
            <x-alert :title="$upload->failure" icon="o-x-circle" class="alert-error alert-soft" data-testid="failure" />
        @endif

        @error('upload')
            <x-alert :title="$message" icon="o-x-circle" class="alert-error alert-soft" data-testid="apply-error" />
        @enderror

        @if ($blocked)
            <x-alert icon="o-x-circle" class="alert-error alert-soft items-start" data-testid="upload-errors">
                <div class="grid gap-1.5">
                    <p class="font-semibold">Esta subida no se puede aplicar. Ningún alumno cambió.</p>
                    <ul class="list-disc space-y-1 ps-5">
                        @foreach ($errorsFound as $finding)
                            <li>{{ $finding['label'] }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-alert>
        @endif

        @if ($mustConfirm)
            <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft items-start" data-testid="many-removals">
                <div class="grid gap-1">
                    <p class="font-semibold">Esta subida quita {{ number_format($summary['kardex']['removed']) }} calificaciones y le faltan {{ number_format($summary['counts']['missing_students']) }} alumnos.</p>
                    <p>Revise que los archivos estén completos.</p>
                    <x-checkbox label="Sí, aplicar así" wire:model.live="confirmRemovals" data-testid="confirm-removals" />
                </div>
            </x-alert>
        @endif

        @if ($summary !== null && ! $blocked)
            <div class="grid gap-5 md:grid-cols-2">
                @foreach ([['Alumnos', $studentChanges, $summary['students'], 'student-changes'], ['Kárdex', $kardexChanges, $summary['kardex'], 'kardex-changes']] as [$title, $labels, $values, $testid])
                    <section class="space-y-3" aria-labelledby="{{ $testid }}-title">
                        <h3 id="{{ $testid }}-title" class="text-lg font-bold">{{ $title }}</h3>
                        <dl class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100" data-testid="{{ $testid }}">
                            @foreach ($labels as $key => $label)
                                <div class="flex items-baseline justify-between gap-3 px-4 py-2.5">
                                    <dt>{{ $label }}</dt>
                                    <dd @class(['font-mono text-[15px] font-semibold tabular-nums', 'text-neutral' => $values[$key] === 0])>{{ number_format($values[$key]) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endforeach
            </div>

            @if ($summary['kardex']['terms'] !== [])
                <section class="space-y-3" aria-labelledby="terms-title">
                    <h3 id="terms-title" class="text-lg font-bold">Calificaciones por periodo</h3>
                    <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
                        <table class="table" data-testid="terms">
                            <thead>
                                <tr><th>Periodo</th><th class="text-end">Nuevas</th><th class="text-end">Cambiadas</th><th class="text-end">Quitadas</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($summary['kardex']['terms'] as $row)
                                    <tr wire:key="term-{{ $row['term'] ?? 'none' }}">
                                        <td class="font-mono font-semibold">{{ $row['term'] ?? 'Sin periodo' }}</td>
                                        @foreach (['added', 'changed', 'removed'] as $key)
                                            <td class="text-end font-mono tabular-nums">{{ number_format($row[$key]) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        @endif

        @if ($warnings !== [])
            <section class="space-y-3" aria-labelledby="warnings-title">
                <h3 id="warnings-title" class="text-lg font-bold">Avisos</h3>
                <ul class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100" data-testid="upload-warnings">
                    @foreach ($warnings as $finding)
                        <li wire:key="warning-{{ $finding['code'] }}" class="grid grid-cols-[3rem_minmax(0,1fr)] gap-x-3 px-4 py-2.5">
                            <span class="text-end font-mono text-[15px] font-semibold tabular-nums">{{ number_format($finding['count']) }}</span>
                            <span>{{ $finding['label'] }}@if ($finding['sample'] !== '')<span class="block text-[12.5px] break-words text-neutral">{{ $finding['sample'] }}</span>@endif</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @if ($pending)
        <footer class="flex flex-wrap items-center gap-2 border-t border-base-300 bg-base-100 px-5 py-3">
            <p class="me-auto max-md:w-full">
                @if ($blocked)
                    <span class="text-neutral">Con errores no se aplica.</span>
                @else
                    <span class="font-semibold">{{ number_format($summary['counts']['students']) }} alumnos</span> en el archivo.
                @endif
            </p>
            <x-button label="Descartar" class="btn-ghost max-md:h-11 max-md:flex-1" wire:click="discard" spinner="discard" data-testid="discard" />
            @if ($blocked)
                <x-button label="Subir otra vez" icon="o-arrow-up-tray" class="btn-primary max-md:h-11 max-md:flex-1" wire:click="openUpload" spinner="openUpload" />
            @else
                <x-button label="Aplicar cambios" class="btn-primary max-md:h-11 max-md:flex-1" wire:click="apply" spinner="apply" :disabled="$mustConfirm && ! $confirmRemovals" data-testid="apply" />
            @endif
        </footer>
    @endif
</div>
