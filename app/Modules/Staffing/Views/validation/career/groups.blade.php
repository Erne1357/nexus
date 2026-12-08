{{--
    Los grupos de una materia en «Validar la carga» del coordinador (1.121; LV-01, LV-03), iguales en la tabla y en la
    tarjeta: cada grupo es un bloque con su letra y sus sesiones (`x-core::session-chip`, sin salón: el salón lo pone el
    departamento) o el faltante «Sin horario». LV-01: el grupo con docente va en la superficie «asignado» (relleno lila y
    riel de 4 px). Esta pantalla nunca dice quién es el docente (la coordinación no lo ve aquí): solo si ya lo hay, y por eso
    no resuelve enlaces de docente. `$row` es un CareerLoadSubject.
--}}
<div class="grid gap-1" data-testid="subject-groups">
    @foreach ($row->groups as $line)
        @php($assigned = $line['group']->teacher_id !== null)
        <div @class(['flex flex-wrap items-center gap-x-2 gap-y-1 rounded py-1 pr-2', 'bg-base-200 pl-2' => ! $assigned, 'pl-3.5 '.\App\Modules\Core\Support\AssignedSurface::SURFACE => $assigned]) data-group="{{ $line['group']->id }}" @if ($assigned) data-assigned @endif>
            <span @class(['whitespace-nowrap font-mono text-[15px] font-bold leading-tight', \App\Modules\Core\Support\AssignedSurface::KEY => $assigned]) data-group-key><span class="sr-only">Grupo </span>{{ $line['group']->code }}</span>
            @forelse ($line['chips'] as $chip)
                <x-core::session-chip :label="$chip['label']" :rooms="false" />
            @empty
                <x-core::missing-chip label="Sin horario" />
            @endforelse
        </div>
    @endforeach
</div>
