{{--
    La revisión de una subida en el drawer: sus errores, la confirmación si quita demasiados grupos, qué cambia por tipo y los
    avisos. Por aplicar, el pie lleva «Descartar» y «Aplicar a la oferta»; ya aplicada o descartada, solo se consulta.
--}}
@use('App\Modules\AcademicLoad\Enums\OfferChange')
@php
    $summary = $upload->summary;
    $counts = $summary['changes'];
    $blocked = $errorsFound !== [];
    $mustConfirm = $pending && ! $blocked && $summary['needs_confirmation'];
@endphp
<div class="flex h-dvh flex-col">
    @include('academic-load::forecast-accuracy.drawer-header', ['id' => 'offer-panel-title', 'title' => 'Subida del '.$upload->created_at->translatedFormat('j \d\e F, G:i'), 'subtitle' => $upload->groups_file.' y '.$upload->sessions_file])

    <div class="flex-1 space-y-5 overflow-y-auto bg-base-200 px-5 py-4">
        @unless ($pending)
            <div>@include('academic-load::sii-offer.status')</div>
        @endunless

        @error('upload')
            <x-alert :title="$message" icon="o-x-circle" class="alert-error alert-soft" data-testid="apply-error" />
        @enderror

        @if ($blocked)
            <x-alert icon="o-x-circle" class="alert-error alert-soft items-start" data-testid="offer-errors">
                <div class="grid gap-1.5">
                    <p class="font-semibold">Esta subida no se puede aplicar. La oferta no cambió.</p>
                    <ul class="list-disc space-y-1 ps-5">
                        @foreach ($errorsFound as $finding)
                            <li>{{ $finding['label'] }}@if ($finding['count'] > 0): <span class="font-mono font-semibold">{{ number_format($finding['count']) }}</span>@endif
                                @if ($finding['sample'] !== '')<span class="block text-[12.5px]">{{ $finding['sample'] }}</span>@endif</li>
                        @endforeach
                    </ul>
                    <p>Descargue otra vez los dos archivos del SII y súbalos juntos.</p>
                </div>
            </x-alert>
        @endif

        @if ($mustConfirm)
            <x-alert icon="o-exclamation-triangle" class="alert-warning alert-soft items-start" data-testid="many-removals">
                <div class="grid gap-1">
                    <p class="font-semibold">Esta subida quita {{ number_format($counts['removed']) }} de {{ number_format($summary['counts']['current_groups']) }} grupos.</p>
                    <p>Los alumnos dejarán de verlos. Revise que el archivo de grupos esté completo.</p>
                    <x-checkbox label="Sí, quitar los {{ number_format($counts['removed']) }} grupos" wire:model.live="confirmRemovals" data-testid="confirm-removals" />
                </div>
            </x-alert>
        @endif

        @unless ($blocked)
            <section class="space-y-3" aria-labelledby="changes-title">
                <h3 id="changes-title" class="text-lg font-bold">Qué cambia</h3>
                <div role="group" aria-label="Tipo de cambio" class="join max-md:grid max-md:grid-cols-2">
                    @foreach (OfferChange::cases() as $option)
                        <button type="button" wire:click="$set('change', '{{ $option->value }}')" aria-pressed="{{ $chosenChange === $option ? 'true' : 'false' }}" data-testid="change-{{ $option->value }}"
                            @class(['btn join-item gap-2 max-md:h-12', 'btn-primary' => $chosenChange === $option])>
                            {{ $option->label() }} <span class="font-mono text-[13px] tabular-nums">{{ number_format($counts[$option->value]) }}</span>
                        </button>
                    @endforeach
                </div>

                @if ($changes === [])
                    <p class="rounded-box border border-base-300 bg-base-100 px-4 py-6 text-center text-neutral">Sin cambios de este tipo.</p>
                @else
                    <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
                        <table class="table max-md:block" data-testid="changes">
                            <thead class="max-md:hidden">
                                <tr>
                                    <th>Clave</th>
                                    <th>Grupo</th>
                                    <th>Materia</th>
                                    <th>{{ $chosenChange->comparesValues() ? 'Antes' : 'Horario' }}</th>
                                    @if ($chosenChange->comparesValues()) <th>Después</th> @endif
                                </tr>
                            </thead>
                            <tbody class="max-md:block">
                                @foreach ($changes as $row)
                                    <tr wire:key="{{ $chosenChange->value }}-{{ $row['sii_code'] }}-{{ $row['code'] }}" class="align-top max-md:block max-md:border-b max-md:border-base-300 max-md:py-2 max-md:last:border-0">
                                        <td class="font-mono font-semibold whitespace-nowrap max-md:inline-block max-md:border-0 max-md:py-0.5 max-md:pe-0">{{ $row['sii_code'] }}</td>
                                        <td class="font-mono font-semibold max-md:inline-block max-md:border-0 max-md:py-0.5">{{ $row['code'] }}</td>
                                        <td class="max-md:block max-md:border-0 max-md:py-0.5">{{ $row['subject'] }}</td>
                                        @if ($chosenChange->comparesValues())
                                            <td class="text-neutral max-md:block max-md:border-0 max-md:py-0.5"><span class="md:hidden">Antes: </span>{{ $row['before'] }}</td>
                                            <td class="font-semibold max-md:block max-md:border-0 max-md:py-0.5"><span class="font-normal text-neutral md:hidden">Después: </span>{{ $row['after'] }}</td>
                                        @else
                                            <td class="max-md:block max-md:border-0 max-md:py-0.5">{{ $chosenChange === OfferChange::Removed ? $row['before'] : $row['after'] }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($counts[$chosenChange->value] > count($changes))
                        <p class="text-sm text-neutral">Se muestran los primeros {{ count($changes) }} de {{ number_format($counts[$chosenChange->value]) }}.</p>
                    @endif
                @endif
            </section>
        @endunless

        @if ($warnings !== [])
            <section class="space-y-3" aria-labelledby="warnings-title">
                <h3 id="warnings-title" class="text-lg font-bold">Avisos</h3>
                <ul class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100" data-testid="offer-warnings">
                    @foreach ($warnings as $finding)
                        <li wire:key="warning-{{ $finding['code'] }}" class="grid grid-cols-[3rem_minmax(0,1fr)] gap-x-3 px-4 py-2.5">
                            <span class="text-end font-mono text-[15px] font-semibold tabular-nums">{{ number_format($finding['count']) }}</span>
                            <span>{{ $finding['label'] }}<span class="block text-[12.5px] break-words text-neutral">{{ $finding['sample'] }}</span></span>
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
                    <span class="font-semibold">{{ number_format($summary['counts']['groups']) }} grupos</span> quedarán en la oferta de {{ $upload->term->name }}.
                @endif
            </p>
            <x-button label="Descartar" class="btn-ghost max-md:h-11 max-md:flex-1" wire:click="discard" spinner="discard" data-testid="discard" />
            @if ($blocked)
                <x-button label="Subir otra vez" icon="o-arrow-up-tray" class="btn-primary max-md:h-11 max-md:flex-1" wire:click="openUpload" spinner="openUpload" />
            @else
                <x-button label="Aplicar a la oferta" class="btn-primary max-md:h-11 max-md:flex-1" wire:click="apply" spinner="apply" :disabled="$mustConfirm && ! $confirmRemovals" data-testid="apply" />
            @endif
        </footer>
    @endif
</div>
