{{--
    Acciones de un registro de la lista (DESIGN.md, "Acciones de fila" y «Revisión por registro»), las mismas en la tabla
    y en los renglones del celular: una visible y «Acciones» con lo demás.

    - Docentes: la acción visible es «Marcar revisado», en la columna «Revisión». En «Acciones»: ficha, disponibilidad, el
      correo institucional (abre su recuadro, también con la revisión validada: CV-S2, D11), «Observaciones» (el drawer,
      también en lectura), «Agregar observación», «Quitar «Revisado»» y, al final, «Desasignar de <departamento>» (CV8, D8 y
      D10), que abre el modal con la consecuencia y el motivo opcional, «Inhabilitar» y «Fallecido» (CV19, inactivo en todo
      el Tec), solo para quien tiene esos permisos (CV25: no la jefatura); si no se puede (CV-S8: ocupa un puesto), quedan deshabilitados con su motivo escrito en su segundo renglón.
    - Lo demás: «Editar» visible (o «Ver» si el usuario no corrige), que abre el drawer; en «Acciones», «Agregar
      observación», «Quitar «Revisado»» y «Activar/Desactivar» (materias y salones; en carreras y planes abre el modal de CV20) o su motivo.

    Lo que el rol o el estado no permite se queda en el menú, deshabilitado y con su motivo escrito; a quien solo mira
    (Subdirección, el admin) no se le muestra (tarea 1.21). Enter en una fila abre `data-row-enter`. `$record`,
    `$inTable`; `$current`, `$marks` y `$teacherRows` son de review.php.
--}}
@php($code = $record->code ?? $record->rfc)
@php($teachers = $current['review']->catalog === \App\Modules\CatalogValidation\Enums\Catalog::Teachers)
@php($row = $teacherRows[$record->id] ?? null)
@php($mark = $marks[$record->id] ?? null)
@php($viewOnly = $current['viewOnly'])
{{-- CV14: un docente inactivo no se valida: solo ficha, disponibilidad y ver. --}}
@php($inactive = $teachers && ! $record->is_active)
{{-- 1.24.3: las páginas a las que se sale de aquí ofrecen «Regresar» a este departamento y catálogo. --}}
@php($back = \App\Modules\Core\Support\ValidationReturn::params($current['review']->owner_id, $current['review']->catalog->value))
@php($departmentName = $current['review']->department?->name)
<div @class(['flex items-center gap-1', 'justify-end whitespace-nowrap' => $inTable])>
    @unless ($teachers)
        <x-button
            :icon="$current['canEdit'] ? 'o-pencil-square' : 'o-eye'"
            wire:click="edit('{{ $record->id }}')"
            aria-label="{{ $current['canEdit'] ? 'Editar' : 'Ver' }} {{ $code }}"
            :data-testid="$inTable ? 'edit-'.$code : null"
            data-row-enter
            class="btn-ghost btn-sm max-md:h-11"
            spinner="edit('{{ $record->id }}')"
        >
            <span @class(['max-[1199px]:hidden' => $inTable && ! ($compactEdit ?? false), 'max-[1599px]:hidden' => $inTable && ($compactEdit ?? false)])>{{ $current['canEdit'] ? 'Editar' : 'Ver' }}</span>
        </x-button>
    @endunless

    <x-core::row-menu :name="$code" :compact="$inTable">
        @if ($teachers)
            <x-core::row-menu-item label="Ficha" :href="route('faculty.teachers.show', ['teacher' => $record->id, ...$back])" :data-testid="$inTable ? 'record-'.$code : null" />
            <x-core::row-menu-item label="Disponibilidad" :href="route('faculty.teachers.availability', ['teacher' => $record->id, ...$back])" />
            @if ($inactive)
                {{-- CV14: sin correo, observaciones ni baja. --}}
            @elseif ($row['emailReason'] === null)
                <x-core::row-menu-item
                    :label="$record->institutional_email ? 'Cambiar correo institucional' : 'Agregar correo institucional'"
                    data-email-open="{{ $record->id }}"
                    data-email-name="{{ $record->name }}"
                    data-email-current="{{ $record->institutional_email }}"
                    :data-testid="$inTable ? 'email-'.$code : null"
                />
            @elseif (! $viewOnly)
                <x-core::row-menu-item :label="$record->institutional_email ? 'Cambiar correo institucional' : 'Agregar correo institucional'" disabled :reason="$row['emailReason']" />
            @endif
            <x-core::row-menu-item
                label="{{ $inactive ? 'Ver observaciones' : 'Observaciones' }}"
                wire:click="edit('{{ $record->id }}')"
                :spinner="'edit(\''.$record->id.'\')'"
                :data-testid="$inTable ? 'observations-'.$code : null"
            />
        @endif

        @if ($inactive)
            {{-- CV14 --}}
        @elseif ($current['canFlag'])
            <x-core::row-menu-item
                label="Agregar observación"
                wire:click="edit('{{ $record->id }}')"
                :spinner="'edit(\''.$record->id.'\')'"
                :data-testid="$inTable ? 'flag-'.$code : null"
            />
        @elseif (! $viewOnly)
            <x-core::row-menu-item label="Agregar observación" disabled :reason="$current['flagReason']" />
        @endif

        @if ($mark !== null && $current['canMark'] && ! $inactive)
            <x-core::row-menu-item
                label="Quitar «Revisado»"
                :reason="$mark['long']"
                wire:click="setReviewed('{{ $record->id }}', false)"
                :spinner="'setReviewed(\''.$record->id.'\', false)'"
                :data-testid="$inTable ? 'unmark-'.$code : null"
            />
        @endif

        {{-- CV26: quien no hace las bajas las pide a Recursos Humanos. --}}
        @if ($teachers && ! $viewOnly && ! $inactive && $row['canRequest'])
            <div role="separator" class="my-1 border-t border-base-300"></div>
            <x-core::row-menu-item
                label="Solicitar baja"
                wire:click="askRequest('{{ $record->id }}')"
                :spinner="'askRequest(\''.$record->id.'\')'"
                :data-testid="$inTable ? 'request-discharge-'.$code : null"
            />
        @endif

        {{-- CV25: a la jefatura no se le muestran las bajas; las hacen Recursos Humanos, la Subdirección y el admin. --}}
        @if ($teachers && ! $viewOnly && ! $inactive && ($row['canDischarge'] || $row['canDisable']))
            <div role="separator" class="my-1 border-t border-base-300"></div>
            @if ($row['canDischarge'])
                @if ($row['dischargeReason'] === null)
                    <x-core::row-menu-item
                        :label="'Desasignar de '.$departmentName"
                        danger
                        wire:click="askDischarge('{{ $record->id }}')"
                        :spinner="'askDischarge(\''.$record->id.'\')'"
                        :data-testid="$inTable ? 'discharge-'.$code : null"
                    />
                @else
                    <x-core::row-menu-item :label="'Desasignar de '.$departmentName" disabled :reason="$row['dischargeReason']" />
                @endif
            @endif
            @if ($row['canDisable'])
                {{-- CV19: «Inhabilitar» (no se sabe qué pasó) y «Fallecido»: inactivo en todo el Tec. --}}
                @foreach (['unknown' => ['Inhabilitar', 'disable'], 'deceased' => ['Fallecido', 'deceased']] as $kind => [$label, $testid])
                    @if ($row['disableReason'] === null)
                        <x-core::row-menu-item
                            :label="$label"
                            danger
                            wire:click="askDisable('{{ $record->id }}', '{{ $kind }}')"
                            :spinner="'askDisable(\''.$record->id.'\', \''.$kind.'\')'"
                            :data-testid="$inTable ? $testid.'-'.$code : null"
                        />
                    @else
                        <x-core::row-menu-item :label="$label" disabled :reason="$row['disableReason']" />
                    @endif
                @endforeach
            @endif
        @endif

        @if (isset($claims[$record->id]) && ! $viewOnly)
            {{-- CV16: solo los que reclamó esta revisión, y mientras no esté validada. --}}
            @if ($current['claimReason'] === null)
                <x-core::row-menu-item
                    label="Soltar"
                    danger
                    wire:click="askRelease('{{ $record->id }}')"
                    :spinner="'askRelease(\''.$record->id.'\')'"
                    :data-testid="$inTable ? 'release-'.$code : null"
                />
            @else
                <x-core::row-menu-item label="Soltar" disabled reason="La revisión ya está validada: reábrala para soltar un salón." />
            @endif
        @endif

        @if (! $teachers && ! $viewOnly)
            @if ($current['canToggle'])
                @if (in_array($current['review']->catalog, [\App\Modules\CatalogValidation\Enums\Catalog::Careers, \App\Modules\CatalogValidation\Enums\Catalog::StudyPlans], true))
                    {{-- CV20: el modal dice cuántos alumnos activos tiene y qué pasa (en lugar de la confirmación corta). --}}
                    <x-core::row-menu-item
                        :label="$record->is_active ? 'Desactivar' : 'Activar'"
                        :danger="$record->is_active"
                        wire:click="askActive('{{ $record->id }}')"
                        :spinner="'askActive(\''.$record->id.'\')'"
                        :data-testid="$inTable ? 'toggle-'.$code : null"
                    />
                @else
                    <x-core::row-menu-item
                        :label="$record->is_active ? 'Desactivar' : 'Activar'"
                        :danger="$record->is_active"
                        wire:click="toggleActive('{{ $record->id }}')"
                        x-confirm="{{ $record->is_active ? 'Deja de ofrecerse en el catálogo.' : 'Vuelve a ofrecerse en el catálogo.' }}"
                        data-confirm-title="{{ $record->is_active ? '¿Desactivar '.$code.'?' : '¿Activar '.$code.'?' }}"
                        data-confirm-button="{{ $record->is_active ? 'Desactivar' : 'Activar' }}"
                        data-confirm-tone="{{ $record->is_active ? 'error' : 'primary' }}"
                        :spinner="'toggleActive(\''.$record->id.'\')'"
                    />
                @endif
            @else
                <x-core::row-menu-item :label="$record->is_active ? 'Desactivar' : 'Activar'" disabled :reason="$current['toggleReason']" />
            @endif
        @endif
    </x-core::row-menu>
</div>
