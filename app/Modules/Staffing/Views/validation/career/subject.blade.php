{{--
    La materia de una fila de «Validar la carga» del coordinador (1.93, 1.120 y 1.121), igual en la tabla y en la tarjeta:
    su nombre es `x-core::subject-link` (al catálogo si quien mira lo puede abrir, LV-02), la clave en Mono, el departamento
    si no es el de la mayoría y «Imparte: <departamento>» (GD-01) si el grupo lo imparte un departamento distinto del de la
    materia. `$row` es un CareerLoadSubject y `$majorityDepartment` viene de la página.
--}}
<div class="font-semibold leading-snug"><x-core::subject-link :id="$row->subject->id" :name="$row->subject->name" /></div>
<div class="font-mono text-xs text-neutral">{{ $row->subject->code }}@if ((string) $row->department->getKey() !== (string) $majorityDepartment) · {{ $row->department->code }}@endif</div>
@if ((string) $row->department->getKey() !== (string) $row->subject->department_id)
    <x-core::status-badge tone="info" icon="o-building-office-2" :label="'Imparte: '.$row->department->name" class="mt-1" data-testid="teaching-tag" />
@endif
