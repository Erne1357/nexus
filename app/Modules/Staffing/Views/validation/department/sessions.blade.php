{{--
    Las sesiones del grupo en «Validar la carga» del departamento (LV-02, LV-03; DESIGN.md, «Lenguaje de la carga»), las
    mismas en la fila de la tabla y en la tarjeta: cada sesión es `x-core::session-chip` (con el salón enlazado al mapa si
    se puede o el faltante «Sin salón»), «Sin horario» es el faltante y «Salones distintos» el aviso. Con `$quiet` (la tabla) lo que falta no se pinta aquí: lo dice la columna «Revisión» una sola vez (LV-02). Los choques van en
    la columna «Para revisar» (`validation.department.checks`). `$line` es una fila de DepartmentLoadReview::rows().
--}}
@php($row = $line['row'])
@php($quiet ??= false)
<div class="flex flex-wrap items-center gap-1.5" data-testid="group-sessions">
    @foreach ($row->chips as $chip)
        <x-core::session-chip :label="$chip['label']" :room-id="$chip['roomId']" :room="$chip['room']" :virtual="$chip['virtual']" :rooms="! $quiet" />
    @endforeach
    @if ($row->unscheduled)
        @if ($quiet)
            <span class="text-neutral" aria-hidden="true">—</span><span class="sr-only">Sin horario</span>
        @else
            <x-core::missing-chip label="Sin horario" />
        @endif
    @endif
    @if ($row->mixedRooms)
        <x-core::notice-chip label="Salones distintos" message="Sus sesiones usan más de un salón (aviso, no impide cerrar)" data-testid="mixed-rooms" />
    @endif
</div>
