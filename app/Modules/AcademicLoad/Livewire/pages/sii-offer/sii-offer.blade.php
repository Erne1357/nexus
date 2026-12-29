{{--
    Oferta del SII (tarea 1.231; DESIGN.md, «Oferta del SII»: variante C «Historial y panel»). Arriba, la oferta vigente del
    periodo; debajo, sus subidas. Subir y revisar va en el drawer (`academic-load::sii-offer.*`).
--}}
@use('App\Modules\AcademicLoad\Enums\OfferChange')
<div class="space-y-5">
    <x-header title="Oferta del SII" size="text-[1.625rem] md:text-3xl" weight="font-bold" class="mb-4!" use-h1 separator progress-indicator>
        <x-slot:subtitle class="text-sm text-neutral!">Grupos y horarios del SII que ven los alumnos.</x-slot:subtitle>
    </x-header>

    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
        <div class="w-full md:w-52"><x-select wire:model.live="term" aria-label="Periodo" :options="$terms->map(fn ($option) => ['id' => $option->code, 'name' => $option->name])->all()" class="w-full max-md:h-11" data-testid="offer-term" /></div>
        <x-button label="Subir archivos" icon="o-arrow-up-tray" class="btn-primary max-md:h-11 max-md:w-full" wire:click="openUpload" spinner="openUpload" :disabled="$chosenTerm === null" data-testid="open-upload" />
    </div>

    @if ($current !== null)
        <dl class="flex flex-wrap gap-x-9 gap-y-3.5 rounded-box border border-base-300 bg-base-100 p-4" data-testid="current-offer">
            @foreach ([
                ['Grupos en la oferta', number_format($current['groups']), true],
                ['Clases', number_format($current['classes']), true],
                ['Grupos con docente', number_format($current['with_teacher']), true],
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
    @endif

    <section class="space-y-3" aria-labelledby="uploads-title">
        <h2 id="uploads-title" class="text-lg font-bold">Subidas</h2>
        @if ($uploads->isEmpty())
            <p class="rounded-box border border-base-300 bg-base-100 px-4 py-8 text-center text-neutral" data-testid="no-uploads">Todavía no se ha subido la oferta de este periodo.</p>
        @else
            <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
                <table class="table max-md:block" data-testid="uploads">
                    <thead class="max-md:hidden">
                        <tr>
                            <th>Subida</th>
                            <th>Subió</th>
                            @foreach (OfferChange::cases() as $option)
                                <th class="text-end">{{ $option->label() }}</th>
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
                                @foreach (OfferChange::cases() as $option)
                                    <td class="text-end max-md:border-0 max-md:py-1 max-md:text-start">
                                        <span class="text-neutral md:hidden">{{ $option->label() }}</span>
                                        <span class="font-mono font-semibold tabular-nums">{{ number_format($row->summary['changes'][$option->value] ?? 0) }}</span>
                                    </td>
                                @endforeach
                                <td class="max-md:border-0 max-md:py-1">@include('academic-load::sii-offer.status', ['upload' => $row])</td>
                                <td class="text-end whitespace-nowrap max-md:border-0 max-md:py-1">
                                    <x-button :label="$row->status === \App\Modules\AcademicLoad\Enums\OfferUploadStatus::Reviewed ? 'Revisar' : 'Ver'" class="btn-ghost btn-sm max-md:h-11" wire:click="open('{{ $row->id }}')" spinner="open('{{ $row->id }}')"
                                        aria-label="Ver la subida del {{ $row->created_at->translatedFormat('j \d\e F, G:i') }}" data-testid="open-{{ $row->id }}" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <x-drawer wire:model.live="showPanel" right close-on-escape class="w-full max-w-[860px] p-0!" role="dialog" aria-modal="true" aria-labelledby="offer-panel-title" data-testid="offer-panel">
        @if ($showPanel && $upload)
            @include('academic-load::sii-offer.review')
        @elseif ($showPanel)
            @include('academic-load::sii-offer.upload')
        @endif
    </x-drawer>
</div>
