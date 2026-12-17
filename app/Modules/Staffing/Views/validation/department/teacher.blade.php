{{--
    El docente del grupo en «Validar la carga» del departamento (LV-01, LV-02, LV-03): la ficha lila enlazada a su ficha
    si quien mira la puede abrir, o el faltante «Sin docente» con «Asignar», que abre el cajón en la pestaña del docente.
    Igual en la tabla y en la tarjeta. `$group` y `$subject` vienen de la fila.
--}}
@php($quiet ??= false)
@if ($group->teacher_id !== null)
    <x-core::teacher-link :id="$group->teacher_id" :name="$group->teacher?->name" />
@elseif ($quiet)
    <span class="text-neutral" aria-hidden="true">—</span><span class="sr-only">Sin docente</span>
@else
    <span class="inline-flex flex-wrap items-center gap-x-1.5 gap-y-1">
        <x-core::missing-chip label="Sin docente" data-testid="no-teacher" />
        <button type="button" class="btn btn-ghost btn-xs max-md:h-11" wire:click="$dispatchTo('staffing::components.current-load-drawer', 'open-load-group', { id: '{{ $group->id }}', reviewing: true })" aria-label="Asignar docente al grupo {{ $group->code }} de {{ $subject->code }}">Asignar</button>
    </span>
@endif
