{{--
    «Sus grupos» (tarea 1.234, maqueta B): un renglón por grupo, por hora de inicio, con su horario, sus salones y, si el
    periodo tiene oferta del SII, los inscritos de la clase completa. Bajo la materia va su carrera; con paralelos,
    «<principal> y N paralelos» abre el desglose de ese grupo. Con la caja de menos de 48rem, cada grupo se apila y los inscritos quedan a la derecha.
--}}
@php
    $enrollment = $offer !== null;
    $rowGrid = $enrollment
        ? '@[48rem]:grid-cols-[minmax(0,2fr)_4.5rem_minmax(0,1.7fr)_minmax(0,0.9fr)_6rem]'
        : '@[48rem]:grid-cols-[minmax(0,2fr)_4.5rem_minmax(0,1.7fr)_minmax(0,0.9fr)]';
@endphp
<section class="space-y-3 pt-2" aria-labelledby="my-groups-title" data-testid="my-load-groups">
    <h2 id="my-groups-title" class="text-lg font-bold">Sus grupos</h2>
    <div class="@container overflow-hidden rounded-box border border-base-300 bg-base-100">
        <div aria-hidden="true" @class(['hidden gap-x-4 border-b border-base-300 bg-secondary/40 px-4 py-2 text-sm text-neutral @[48rem]:grid', $rowGrid])>
            <span>Materia</span>
            <span>Grupo</span>
            <span>Horario</span>
            <span>Salón</span>
            @if ($enrollment)<span class="text-end">Inscritos</span>@endif
        </div>
        <ul class="divide-y divide-base-300">
            @foreach ($rows as $row)
                <li wire:key="my-group-{{ $row['id'] }}" class="px-4 py-3" data-testid="my-group-{{ $row['id'] }}">
                    <div @class(['grid items-center gap-x-4 gap-y-0.5', 'grid-cols-[minmax(0,1fr)_auto]' => $enrollment, $rowGrid])>
                        <b class="min-w-0 leading-snug">{{ $row['subject_name'] }}</b>
                        <span class="col-start-1 text-sm @[48rem]:col-start-auto @[48rem]:text-base"><span class="text-neutral @[48rem]:sr-only">Grupo </span><span class="font-mono font-semibold">{{ $row['code'] }}</span></span>
                        <span class="col-start-1 text-sm @[48rem]:col-start-auto @[48rem]:text-base">{{ $row['summary'] }}</span>
                        <span class="col-start-1 flex flex-wrap gap-x-2 text-sm @[48rem]:col-start-auto @[48rem]:text-base">
                            @forelse ($row['rooms'] as $room)
                                <span><span class="text-neutral @[48rem]:sr-only">Salón </span><span class="font-mono">{{ $room['code'] }}</span></span>
                            @empty
                                <span class="text-neutral">Sin salón</span>
                            @endforelse
                        </span>
                        @if ($enrollment)
                            <span class="col-start-2 row-span-4 row-start-1 self-center text-end @[48rem]:col-start-auto @[48rem]:row-span-1 @[48rem]:row-start-auto" data-testid="my-group-enrolled">
                                @if ($row['enrollment'] === null)
                                    <span class="text-sm text-neutral">No está en el SII</span>
                                @else
                                    <span class="block font-mono text-xl font-semibold leading-tight">{{ $row['enrollment']['total'] }}</span>
                                    <span class="text-xs text-neutral @[48rem]:sr-only">inscritos</span>
                                @endif
                            </span>
                        @endif
                    </div>
                    {{-- Cada grupo dice de qué carrera es; con varias, el desglose lleva el nombre de su materia para que no parezca general. --}}
                    @php $careers = $row['enrollment']['careers'] ?? []; @endphp
                    @if (count($careers) === 1)
                        <p class="mt-0.5 text-sm text-neutral" data-testid="my-group-career">{{ $careers[0]['name'] }}</p>
                    @elseif ($careers !== [])
                        <details class="group mt-0.5 text-sm" data-testid="my-group-careers">
                            <summary class="inline-flex min-h-6 cursor-pointer list-none items-center gap-1 font-medium text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-md:min-h-11 [&::-webkit-details-marker]:hidden"><x-icon name="o-chevron-right" class="h-4 w-4 transition-transform group-open:rotate-90 motion-reduce:transition-none" aria-hidden="true" />{{ $careers[0]['name'] }} y {{ count($careers) - 1 }} {{ count($careers) === 2 ? 'paralelo' : 'paralelos' }}</summary>
                            <div class="mt-1 max-w-xl rounded-field bg-base-200 px-3 py-2 md:ms-5">
                                <p class="font-medium">Inscritos en {{ $row['subject_name'] }}, grupo <span class="font-mono">{{ $row['code'] }}</span></p>
                                {{-- La principal es la carrera del grupo padre en el SII; las demás son sus paralelos. --}}
                                @foreach (['Principal' => array_filter($careers, fn (array $career): bool => $career['main']), 'Paralelos' => array_filter($careers, fn (array $career): bool => ! $career['main'])] as $title => $list)
                                    <p class="mt-2 text-neutral">{{ $title }}</p>
                                    <ul class="divide-y divide-base-300">
                                        @foreach ($list as $career)
                                            <li @class(['flex justify-between gap-4 py-1.5', 'font-semibold' => $career['main']])><span>{{ $career['name'] }}</span><span class="font-mono font-semibold">{{ $career['enrolled'] }}</span></li>
                                        @endforeach
                                    </ul>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
