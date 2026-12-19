{{--
    Lo que le falta a un conjunto de grupos (una celda de la retícula o un departamento): sus choques duros, con su
    regla, el grupo y el mensaje del validador, y los grupos sin horario, sin docente y sin salón, cada uno con el
    enlace a la pantalla que lo corrige. Con más de un campus en la modalidad, cada grupo lleva la etiqueta de su campus
    (maqueta U2, opción A). `$detail` sale de ConflictBoardQuery::detail().
--}}
@php($tagged = isset($campusOptions) && $campusOptions->count() > 1)
@php($campusOf = fn (array $g): ?object => $tagged && $g['campus_code'] !== '' ? (object) ['code' => $g['campus_code'], 'name' => $g['campus_name']] : null)
<div class="divide-y divide-base-300">
    @if ($detail['conflicts'] !== [])
        @php($total = array_sum(array_map(fn (array $entry): int => count($entry['items']), $detail['conflicts'])))
        <section class="py-3" aria-labelledby="{{ $prefix }}-hard">
            <h3 id="{{ $prefix }}-hard" class="mb-2 flex flex-wrap items-center gap-2 font-semibold"><x-icon name="o-x-circle" class="h-5 w-5 text-error" aria-hidden="true" />Choques duros <x-core::status-badge tone="error" icon="" :label="(string) $total" class="font-mono" /><span class="text-sm font-normal text-neutral">en {{ count($detail['conflicts']) }} {{ count($detail['conflicts']) === 1 ? 'grupo' : 'grupos' }}</span></h3>
            <ul class="grid gap-2 {{ $wide ?? false ? '@3xl:grid-cols-2' : '' }}">
                @foreach ($detail['conflicts'] as $entry)
                    {{-- LV-01: con docente, la ficha del grupo lleva la superficie «asignado». --}}
                    <li wire:key="{{ $prefix }}-g-{{ $entry['group']['id'] }}" @class(['grid content-start gap-2 rounded-field border py-2.5 pe-3', 'border-base-300 ps-3' => $entry['group']['teacher_id'] === null, 'ps-4 '.\App\Modules\Core\Support\AssignedSurface::SURFACE.' '.\App\Modules\Core\Support\AssignedSurface::BORDER => $entry['group']['teacher_id'] !== null]) data-testid="conflict-group-{{ $entry['group']['id'] }}">
                        <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                            <x-core::group-ref :subject-code="$entry['group']['subject_code']" :group-code="$entry['group']['code']" :subject="$entry['group']['subject_name']" :subject-id="$entry['group']['subject_id']"
                                :career="$entry['group']['career_code']" :career-name="$entry['group']['career_name']" :semester="$entry['group']['semester']" :campus="$campusOf($entry['group'])" :assigned="$entry['group']['teacher_id'] !== null" />
                            <x-core::teacher-link :id="$entry['group']['teacher_id']" :name="$entry['group']['teacher_name']" />
                        </div>
                        <ul class="grid gap-1.5">
                            @foreach ($entry['items'] as $item)
                                <li class="flex items-start gap-2" data-testid="conflict-{{ $item['rule'] }}">
                                    <x-core::status-badge tone="error" icon="o-x-circle" :label="$item['rule']" class="mt-px shrink-0 font-mono" />
                                    <span>{{ $item['message'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <div>@include('scheduling::conflicts.fix', ['to' => 'editor', 'group' => $entry['group']['id'], 'campus' => $entry['group']['campus_code'], 'label' => 'Corregir en el editor'])</div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @foreach ([
        ['unscheduled', 'Sin horario', 'o-clock', 'editor', 'Acomodar'],
        ['withoutTeacher', 'Sin docente', 'o-user', 'assign', 'Asignar'],
        ['withoutRoom', 'Sin salón', 'o-building-office', 'editor', 'Asignar salón'],
    ] as [$key, $title, $icon, $to, $label])
        @if ($detail[$key] !== [])
            <section class="py-3" aria-labelledby="{{ $prefix }}-{{ $key }}" data-testid="pending-{{ $key }}">
                <h3 id="{{ $prefix }}-{{ $key }}" class="mb-1 flex items-center gap-2 font-semibold"><x-icon :name="$icon" class="h-5 w-5 text-warning" aria-hidden="true" />{{ $title }} <x-core::status-badge tone="warning" icon="" :label="(string) count($detail[$key])" class="font-mono" /></h3>
                <ul class="grid {{ $wide ?? false ? '@2xl:grid-cols-2 @5xl:grid-cols-3' : '' }}">
                    @foreach ($detail[$key] as $g)
                        <li wire:key="{{ $prefix }}-{{ $key }}-{{ $g['id'] }}" @class(['flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-base-300/60 py-1.5 pe-2 last:border-b-0', 'ps-2' => $g['teacher_id'] === null, 'ps-4 '.\App\Modules\Core\Support\AssignedSurface::SURFACE => $g['teacher_id'] !== null])>
                            <div class="min-w-0 flex-1 basis-60">@include('scheduling::conflicts.group', ['g' => $g, 'campus' => $campusOf($g), 'teacher' => false])</div>
                            @if ($key !== 'withoutTeacher')
                                <x-core::teacher-link :id="$g['teacher_id']" :name="$g['teacher_name']" />
                            @endif
                            @if ($g['inactive_teacher'] ?? false)
                                <x-core::status-badge tone="error" icon="o-user-minus" label="Docente dado de baja" class="shrink-0" data-testid="inactive-teacher" />
                            @endif
                            <span class="shrink-0">@include('scheduling::conflicts.fix', ['to' => $to, 'group' => $g['id'], 'campus' => $g['campus_code'], 'label' => $label])</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach

    @if ($detail['mixedRooms'] !== [])
        <section class="py-3" aria-labelledby="{{ $prefix }}-mixedRooms" data-testid="notice-mixedRooms">
            <h3 id="{{ $prefix }}-mixedRooms" class="mb-1 flex items-center gap-2 font-semibold"><x-icon name="o-building-office-2" class="h-5 w-5 text-info" aria-hidden="true" />Salones distintos{{ ($detail['maxRooms'] ?? 1) > 1 ? ' (más de '.$detail['maxRooms'].')' : '' }} <x-core::status-badge tone="info" icon="" :label="(string) count($detail['mixedRooms'])" class="font-mono" /><span class="text-sm font-normal text-neutral">aviso, no impide cerrar</span></h3>
            <ul class="grid {{ $wide ?? false ? '@2xl:grid-cols-2 @5xl:grid-cols-3' : '' }}">
                @foreach ($detail['mixedRooms'] as $g)
                    <li wire:key="{{ $prefix }}-mixedRooms-{{ $g['id'] }}" @class(['flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-base-300/60 py-1.5 pe-2 last:border-b-0', 'ps-2' => $g['teacher_id'] === null, 'ps-4 '.\App\Modules\Core\Support\AssignedSurface::SURFACE => $g['teacher_id'] !== null])>
                        <div class="min-w-0 flex-1 basis-60">@include('scheduling::conflicts.group', ['g' => $g, 'campus' => $campusOf($g), 'teacher' => true])</div>
                        <span class="flex shrink-0 flex-wrap items-center gap-x-1 text-xs" data-testid="mixed-rooms-{{ $g['id'] }}">@foreach ($g['room_list'] as $entry)<span class="text-neutral">{{ $entry['day'] }}</span> <x-core::room-link :id="$entry['id']" :code="$entry['code']" :empty="false" />@if (! $loop->last)<span class="text-neutral" aria-hidden="true"> · </span>@endif @endforeach</span>
                        <span class="shrink-0">@include('scheduling::conflicts.fix', ['to' => 'editor', 'group' => $g['id'], 'campus' => $g['campus_code'], 'label' => 'Abrir en el editor'])</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($detail['conflicts'] === [] && $detail['unscheduled'] === [] && $detail['withoutTeacher'] === [] && $detail['withoutRoom'] === [])
        <p class="flex items-center gap-2 py-4 text-success"><x-icon name="o-check-circle" class="h-5 w-5" aria-hidden="true" />Todo listo para cerrar.</p>
    @endif
</div>
