{{--
    Los avisos discretos de un docente del ranking, en el renglón de sus etiquetas: «pasa su banda» (HC-08, tarea 1.50:
    con el grupo pasa su banda de horas frente a grupo; va en el bloque «Pasan su banda» y se puede asignar; el título
    dice si falta el oficio de conformidad o si su casilla ya lo aceptó, `banda_aceptada`), «traslado justo» (SC-09,
    poco tiempo para cambiar de campus entre dos de sus sesiones seguidas) y «más de 3 materias» (HC-24, arts. 155 y 156).
--}}
@foreach ($candidate->notices() as $notice => $noticeLabel)
    @php($band = $notice === 'sin_horas')
    @php($subjects = $notice === 'materias_distintas')
    <span @class(['inline-flex items-center gap-1 whitespace-nowrap', 'text-warning' => $band || $subjects, 'text-neutral' => ! ($band || $subjects)])
        title="{{ match (true) {
            $band && $candidate->bandAccepted() => 'Con este grupo pasa su banda de horas frente a grupo, aceptado por el docente (casilla).',
            $band => 'Con este grupo pasa su banda de horas frente a grupo: se puede asignar: sus horas extra quedan como honorarios por autorizar (jefe de depto).',
            $subjects => 'Con este grupo tendría más de 3 materias distintas: el Reglamento docente fija ese máximo (arts. 155 y 156). Se puede asignar.',
            default => 'Entre dos de sus clases seguidas le queda poco tiempo para cambiar de campus.',
        } }}" data-testid="notice-{{ $notice }}">
        <x-icon :name="$band ? 'o-clock' : ($subjects ? 'o-book-open' : 'o-map-pin')" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $noticeLabel }}
    </span>
@endforeach
