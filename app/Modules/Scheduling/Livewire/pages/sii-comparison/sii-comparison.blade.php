{{--
    Carga contra el SII (tarea 1.233; DESIGN.md, «Carga contra el SII»: variante A «Por tipo de diferencia»). Arriba, las cifras;
    debajo, un tipo de diferencia a la vez con lo que dice Nexus y lo que dice el SII.
--}}
@use('App\Modules\Scheduling\Enums\SiiDifference')
<div class="space-y-5">
    <x-header title="Carga contra el SII" size="text-[1.625rem] md:text-3xl" weight="font-bold" class="mb-4!" use-h1 separator progress-indicator>
        @if ($last !== null && $chosenDepartment !== null)
            <x-slot:subtitle class="text-sm text-neutral!">{{ $chosenDepartment->name }}. Oferta del SII del {{ $last->applied_at->timezone(config('app.timezone'))->translatedFormat('j \d\e F, G:i') }}.</x-slot:subtitle>
        @endif
    </x-header>

    <div class="mt-5 flex flex-wrap gap-3">
        <div class="w-full md:w-52"><x-select wire:model.live="term" aria-label="Periodo" :options="$terms->map(fn ($option) => ['id' => $option->code, 'name' => $option->name])->all()" class="w-full max-md:h-11" data-testid="comparison-term" /></div>
        @if ($departments->count() > 1)
            <div class="w-full md:w-80"><x-select wire:model.live="department" aria-label="Departamento" :options="$departments->map(fn ($option) => ['id' => $option->code, 'name' => $option->name])->all()" class="w-full max-md:h-11" data-testid="comparison-department" /></div>
        @endif
    </div>

    @if ($comparison === null)
        <p class="rounded-box border border-base-300 bg-base-100 px-4 py-8 text-center text-neutral" data-testid="no-comparison">
            {{ $last === null ? 'Todavía no se ha aplicado la oferta del SII de este periodo.' : 'Ningún departamento tiene grupos en Nexus en este periodo.' }}
        </p>
    @else
        <dl class="flex flex-wrap gap-x-9 gap-y-3.5 rounded-box border border-base-300 bg-base-100 p-4" data-testid="comparison-summary">
            @foreach ([['Grupos en Nexus', $comparison->groups], ['Iguales', $comparison->same()], ['Con diferencias', $comparison->different], ['Solo en el SII', $comparison->count(SiiDifference::OnlyInSii)]] as [$label, $value])
                <div>
                    <dt class="text-[11.5px] font-medium tracking-[0.09em] text-neutral uppercase">{{ $label }}</dt>
                    <dd class="font-mono text-[15px] font-semibold tabular-nums">{{ number_format($value) }}</dd>
                </div>
            @endforeach
        </dl>

        <div role="group" aria-label="Tipo de diferencia" class="flex flex-wrap gap-2 max-md:grid max-md:grid-cols-2">
            @foreach (SiiDifference::cases() as $option)
                <button type="button" wire:click="$set('difference', '{{ $option->value }}')" wire:key="difference-{{ $option->value }}" aria-pressed="{{ $chosen === $option ? 'true' : 'false' }}" data-testid="difference-{{ $option->value }}"
                    @class(['btn gap-2 max-md:h-12', 'btn-primary' => $chosen === $option, 'border-base-300 bg-base-100' => $chosen !== $option])>
                    {{ $option->label() }} <span class="font-mono text-[13px] tabular-nums">{{ number_format($comparison->count($option)) }}</span>
                </button>
            @endforeach
        </div>

        @if ($rows === [])
            <p class="rounded-box border border-base-300 bg-base-100 px-4 py-6 text-center text-neutral">Sin diferencias de este tipo.</p>
        @else
            <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
                <table class="table max-md:block" data-testid="comparison-rows">
                    <thead class="max-md:hidden">
                        <tr><th>Materia</th><th>Grupo</th><th>En Nexus</th><th>En el SII</th></tr>
                    </thead>
                    <tbody class="max-md:block">
                        @foreach ($rows as $row)
                            <tr wire:key="{{ $chosen->value }}-{{ $row['key'] }}" class="align-top max-md:block max-md:border-b max-md:border-base-300 max-md:py-2 max-md:last:border-0">
                                <td class="font-medium max-md:block max-md:border-0 max-md:py-0.5">{{ $row['subject'] }}</td>
                                <td class="max-md:block max-md:border-0 max-md:py-0.5"><span class="text-neutral md:hidden">Grupo: </span><span class="font-mono font-semibold">{{ $row['code'] }}</span></td>
                                <td class="max-md:block max-md:border-0 max-md:py-0.5"><span class="text-neutral md:hidden">Nexus: </span>{{ $row['nexus'] }}</td>
                                <td class="font-semibold max-md:block max-md:border-0 max-md:py-0.5"><span class="font-normal text-neutral md:hidden">SII: </span>{{ $row['sii'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
