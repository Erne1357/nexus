{{--
    «Ver por» del editor: Semestre · Materia · Docente · Salón (D2). «Materia» abre la lista de materias del
    departamento y sus grupos de cualquier carrera.
--}}
@php
    $segment = 'btn join-item h-10 gap-2 border-base-300 font-medium shrink-0 whitespace-nowrap shadow-none aria-pressed:btn-primary not-aria-pressed:bg-base-100 not-aria-pressed:hover:bg-base-200 max-md:flex-1 max-md:px-2';
@endphp
<fieldset class="fieldset py-0 max-md:w-full md:ms-auto">
    <legend class="fieldset-legend mb-0.5">Ver por</legend>
    <div class="join max-md:flex max-md:w-full" role="group" aria-label="Ver por">
        @foreach (['semestre' => 'Semestre', 'materia' => 'Materia', 'docente' => 'Docente', 'salon' => 'Salón'] as $value => $label)
            <button type="button" wire:click="setView('{{ $value }}')" aria-pressed="{{ $view === $value ? 'true' : 'false' }}" @class([$segment]) data-testid="view-{{ $value }}">{{ $label }}</button>
        @endforeach
    </div>
</fieldset>
