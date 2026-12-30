{{--
    Alumnos y kárdex del SII (tarea 1.237; DESIGN.md, «Oferta del SII»: la misma forma). Arriba, lo vigente; debajo, las subidas.
    Subir y revisar va en el drawer (`imports::sii-students.*`).
--}}
@php
    $columns = [
        ['Alumnos nuevos', fn ($summary) => $summary['students']['added']],
        ['Calificaciones nuevas', fn ($summary) => $summary['kardex']['added']],
        ['Cambiadas', fn ($summary) => $summary['kardex']['changed']],
        ['Quitadas', fn ($summary) => $summary['kardex']['removed']],
    ];
@endphp
<div class="space-y-5" @if ($working) wire:poll.3s @endif>
    <x-header title="Alumnos y kárdex del SII" size="text-[1.625rem] md:text-3xl" weight="font-bold" class="mb-4!" use-h1 separator>
        <x-slot:subtitle class="text-sm text-neutral!">Estatus, semestre y calificaciones de los alumnos, como están en el SII.</x-slot:subtitle>
    </x-header>

    <div class="mt-5 flex justify-end">
        <x-button label="Subir archivos" icon="o-arrow-up-tray" class="btn-primary max-md:h-11 max-md:w-full" wire:click="openUpload" spinner="openUpload" :disabled="$working" data-testid="open-upload" />
    </div>

    <dl class="flex flex-wrap gap-x-9 gap-y-3.5 rounded-box border border-base-300 bg-base-100 p-4" data-testid="current-students">
        @foreach ([
            ['Alumnos', number_format($current['students']), true],
            ['Alumnos activos', number_format($current['active']), true],
            ['Última aplicada', $current['last']?->applied_at->timezone(config('app.timezone'))->translatedFormat('j \d\e F, G:i') ?? 'Ninguna', false],
            ['Subió', $current['last']?->user->name, false],
        ] as [$label, $value, $mono])
            @if (filled($value))
                <div class="min-w-0">
                    <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">{{ $label }}</dt>
                    <dd @class(['text-[15px]', 'font-mono font-semibold tabular-nums' => $mono])>{{ $value }}</dd>
                </div>
            @endif
        @endforeach
    </dl>

    <section class="space-y-3" aria-labelledby="uploads-title">
        <h2 id="uploads-title" class="text-lg font-bold">Subidas</h2>
        @if ($uploads->isEmpty())
            <p class="rounded-box border border-base-300 bg-base-100 px-4 py-8 text-center text-neutral" data-testid="no-uploads">Todavía no se han subido alumnos ni calificaciones por aquí.</p>
        @else
            <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
                <table class="table max-md:block" data-testid="uploads">
                    <thead class="max-md:hidden">
                        <tr>
                            <th>Subida</th>
                            <th>Subió</th>
                            @foreach ($columns as [$label])
                                <th class="text-end">{{ $label }}</th>
                            @endforeach
                            <th>Estado</th>
                            <th><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody class="max-md:block">
                        @foreach ($uploads as $row)
                            <tr wire:key="upload-{{ $row->id }}" class="max-md:grid max-md:grid-cols-2 max-md:border-b max-md:border-base-300 max-md:py-2 max-md:last:border-0">
                                <td class="font-medium whitespace-nowrap max-md:border-0 max-md:py-1">{{ $row->created_at->translatedFormat('j M Y, G:i') }}</td>
                                <td class="max-md:border-0 max-md:py-1">{{ $row->user->name }}</td>
                                @foreach ($columns as [$label, $value])
                                    <td class="text-end max-md:border-0 max-md:py-1 max-md:text-start">
                                        <span class="text-neutral md:hidden">{{ $label }}</span>
                                        <span class="font-mono font-semibold tabular-nums">{{ $row->summary === null ? '—' : number_format($value($row->summary)) }}</span>
                                    </td>
                                @endforeach
                                <td class="max-md:border-0 max-md:py-1">@include('imports::sii-students.status', ['upload' => $row])</td>
                                <td class="text-end whitespace-nowrap max-md:border-0 max-md:py-1">
                                    <x-button :label="$row->status === \App\Modules\Imports\Enums\StudentUploadStatus::Reviewed ? 'Revisar' : 'Ver'" class="btn-ghost btn-sm max-md:h-11" wire:click="open('{{ $row->id }}')" spinner="open('{{ $row->id }}')"
                                        aria-label="Ver la subida del {{ $row->created_at->translatedFormat('j \d\e F, G:i') }}" data-testid="open-{{ $row->id }}" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <x-drawer wire:model.live="showPanel" right close-on-escape class="w-full max-w-[860px] p-0!" role="dialog" aria-modal="true" aria-labelledby="students-panel-title" data-testid="students-panel">
        @if ($showPanel && $upload)
            @include('imports::sii-students.review')
        @elseif ($showPanel)
            @include('imports::sii-students.upload')
        @endif
    </x-drawer>
</div>
