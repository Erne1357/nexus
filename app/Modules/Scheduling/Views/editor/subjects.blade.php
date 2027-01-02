{{--
    «Mis materias» de la vista «Por materia» (D2; maqueta `.impeccable/mocks/decision/horarios-tanda1-2026-12/materia.html`,
    elegida por el usuario): las materias del departamento con grupos en el periodo, campus y modalidad, cada una con
    «N grupos · M sin horario» (sin horas colocadas), y un buscador por clave o nombre (`wire:model.live.debounce`). Abrir
    una materia (`aria-expanded`) muestra sus grupos en cualquier carrera: «CLAVE · grupo», la carrera dueña en una ficha
    Mono, el semestre, «N de M h» con su icono y el docente; elegir un grupo lo abre en la semana de su carrera dueña
    (`pick`, con `aria-pressed`) y, si ya hay uno elegido, queda marcado. Lista y grupos van en su propio desplazamiento.
--}}
<section class="order-1 flex min-h-0 min-w-0 flex-col rounded-box border border-base-300 bg-base-100 desktop:max-h-[calc(100dvh-var(--shell-top)-2rem)]" aria-labelledby="subjects-title" data-testid="subjects">
    <h2 id="subjects-title" class="flex flex-wrap items-center gap-2 px-3.5 pt-3 pb-2 font-bold">
        Mis materias
        <x-core::status-badge tone="neutral" icon="" :label="(string) count($materias)" class="font-mono" />
        @if ($materiaUnscheduled > 0)
            <x-core::status-badge tone="warning" icon="o-exclamation-triangle" :label="$materiaUnscheduled.' sin horario'" />
        @endif
    </h2>
    <div class="px-3 pb-2">
        <x-input icon="o-magnifying-glass" placeholder="Busque una materia o clave" wire:model.live.debounce.250ms="subjectSearch" aria-label="Buscar una materia por clave o nombre" data-testid="subject-search" clearable />
    </div>
    <div class="grid min-h-0 content-start gap-1.5 overflow-y-auto px-3 pb-3" data-testid="subject-list">
        @forelse ($materias as $row)
            @php($open = $row['id'] === $subjectId)
            <div class="grid min-w-0 gap-1.5" wire:key="subject-{{ $row['id'] }}">
                <button type="button" wire:click="chooseSubject('{{ $row['id'] }}')" aria-expanded="{{ $open ? 'true' : 'false' }}" data-subject="{{ $row['id'] }}"
                    @class([
                        'grid w-full min-w-0 cursor-pointer gap-px rounded-field border px-3 py-2 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                        'border-base-300 bg-base-100 hover:border-primary' => ! $open,
                        'border-base-300 bg-base-200' => $open,
                    ])>
                    <span class="flex min-w-0 items-center gap-2">
                        <b class="font-mono text-[13px] font-semibold">{{ $row['code'] }}</b>
                        <x-icon name="o-chevron-down" class="ms-auto h-4 w-4 shrink-0 text-neutral transition-transform motion-reduce:transition-none {{ $open ? '' : '-rotate-90' }}" aria-hidden="true" />
                    </span>
                    <span class="truncate" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                    <span class="flex items-center gap-1.5 text-[12.5px] text-neutral">
                        <span class="font-mono">{{ $row['groups'] }}</span> {{ $row['groups'] === 1 ? 'grupo' : 'grupos' }}
                        @if ($row['unscheduled'] > 0)
                            · <x-icon name="o-exclamation-triangle" class="h-3.5 w-3.5 text-warning" aria-hidden="true" /><span class="text-warning"><span class="font-mono">{{ $row['unscheduled'] }}</span> sin horario</span>
                        @else
                            · todos con horario
                        @endif
                    </span>
                </button>
                @if ($open)
                    <div class="grid gap-1.5 ps-2" data-testid="subject-groups">
                        @foreach ($materiaGroups as $group)
                            @php($done = $group['placed'] >= $group['required'])
                            <button type="button" wire:click="pick('{{ $group['id'] }}')" wire:key="subject-group-{{ $group['id'] }}" aria-pressed="{{ $group['id'] === $groupId ? 'true' : 'false' }}" data-group="{{ $group['id'] }}"
                                class="grid w-full min-w-0 cursor-pointer gap-px rounded-field border border-base-300 bg-base-100 px-3 py-1.5 text-left hover:border-primary aria-pressed:border-primary aria-pressed:ring-3 aria-pressed:ring-primary/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                                <span class="flex min-w-0 items-center justify-between gap-2">
                                    <b class="truncate font-mono text-[13px] font-semibold">{{ $group['label'] }}</b>
                                    <span @class(['inline-flex items-center gap-1 text-xs whitespace-nowrap', 'text-success' => $done, 'text-warning' => ! $done])>
                                        <x-icon :name="$done ? 'o-check-circle' : 'o-exclamation-triangle'" class="h-3.5 w-3.5" aria-hidden="true" /><span><span class="font-mono">{{ $group['placed'] }}</span> de <span class="font-mono">{{ $group['required'] }}</span> h</span>
                                    </span>
                                </span>
                                <span class="flex min-w-0 items-center gap-2 text-[12.5px] text-neutral">
                                    <x-core::status-badge tone="neutral" icon="" :label="$group['career_code']" class="font-mono" />
                                    @if ($group['semester'] !== null)
                                        <span>Semestre <span class="font-mono">{{ $group['semester'] }}</span></span>
                                    @endif
                                </span>
                                <span class="truncate text-[12.5px] {{ $group['teacher'] ? '' : 'text-neutral' }}">{{ $group['teacher'] ?? 'Sin docente' }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <p class="px-1 py-5 text-center text-neutral" data-testid="subjects-empty">
                {{ $subjectSearch === '' ? 'Su departamento no imparte grupos en '.$term->name.' en este campus.' : 'Ninguna materia coincide con «'.$subjectSearch.'».' }}
            </p>
        @endforelse
    </div>
</section>
