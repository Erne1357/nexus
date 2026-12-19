@php
    $states = [
        'proposed' => ['Turno propuesto', 'neutral', 'o-calendar'],
        'in_turn' => ['En su turno', 'info', 'o-clock'],
        'waiting' => ['Espera su turno', 'neutral', 'o-calendar'],
        'expired' => ['Se acabó su turno (pasa a la ronda extra)', 'warning', 'o-clock'],
        'done' => ['Terminó', 'success', 'o-check-circle'],
        'missed' => ['Se le pasó el turno (ronda extra)', 'warning', 'o-exclamation-triangle'],
        'closed_short' => ['Cerró con menos horas (ronda extra)', 'warning', 'o-clock'],
        'unresolved' => ['Sin resolver', 'error', 'o-x-circle'],
    ];
    $when = 'D [de] MMMM [a las] H:mm';
@endphp

<div>
    <div wire:poll.10s data-testid="selection-day">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="w-full sm:w-72">
                <x-select label="Día" wire:model.live="day" :options="$dayOptions" data-testid="day-select" />
            </div>
            @if ($credentialsOff)
                <span class="flex flex-col gap-1">
                    <x-button label="Enviar credenciales a los de este día" icon="o-envelope" class="btn-ghost max-sm:w-full" disabled data-testid="day-credentials-all" />
                    <x-core::dispatch-off-hint :can-see-log="$canSeeLog" data-testid="day-credentials-off" />
                </span>
            @else
                <x-button label="Enviar credenciales a los de este día" icon="o-envelope" class="btn-ghost max-sm:w-full" wire:click="askDayCredentials" spinner="askDayCredentials" data-testid="day-credentials-all" />
            @endif
        </div>

        @if ($draft)
            <x-alert title="Es un borrador: estos son los turnos que propone." description="Los turnos se cambian después de publicarla: al publicar se recalcula el orden. Las credenciales sí se pueden enviar desde ahora." icon="o-pencil" class="alert-info mt-4" data-testid="day-draft" />
        @elseif ($readOnly)
            <x-alert :title="$readOnly" description="Las credenciales se siguen pudiendo enviar." icon="o-lock-closed" class="alert-info mt-4" data-testid="day-read-only" />
        @endif

        @if (! $scheduled && $draft)
            <p class="mt-4 text-sm text-neutral" data-testid="day-no-schedule">Todavía no hay horario de turnos: sale cuando se pone el horario del borrador.</p>
        @elseif (! $scheduled)
            <p class="mt-4 text-sm text-neutral" data-testid="day-no-turns">Esta selección no tiene turnos.</p>
        @elseif ($turns === [])
            <p class="mt-4 text-sm text-neutral" data-testid="day-empty">Sin turnos este día.</p>
        @endif

        <ol class="mt-4 space-y-3" aria-label="Turnos del día">
            @foreach ($turns as $turn)
                <li wire:key="turn-{{ $turn['starts_at']->getTimestamp() }}-{{ $turn['ends_at']->getTimestamp() }}" @class(['rounded-box border p-3 sm:p-4', 'border-info/40 bg-info/10' => $turn['now'], 'border-base-300 bg-base-100' => ! $turn['now'], 'opacity-60' => $turn['past']])>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <p class="font-mono text-lg font-bold">{{ $turn['starts_at']->format('H:i') }} – {{ $turn['ends_at']->format('H:i') }}</p>
                        <span class="text-sm text-neutral">{{ $turn['minutes'] }} min</span>
                        @if ($turn['now'])
                            <x-core::status-badge tone="info" icon="o-clock" label="Ahora" class="badge-sm" />
                        @elseif ($turn['past'])
                            <span class="text-sm text-neutral">Ya pasó</span>
                        @endif
                    </div>
                    @if ($turn['overlaps'] !== [])
                        <p class="mt-1 flex items-start gap-1 text-sm text-info"><x-icon name="o-arrows-up-down" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /><span>Se encima con el turno de {{ implode(', ', $turn['overlaps']) }}: eligen a la vez.</span></p>
                    @endif

                    <ul class="mt-2 divide-y divide-base-300">
                        @foreach ($turn['teachers'] as $row)
                            @php
                                [$label, $tone, $icon] = $states[$row['state']];
                                $access = $row['access'];
                                $teacherId = (string) $row['entry']->teacher_id;
                                $entryId = (string) $row['entry']->id;
                                $blocker = $access['blocker'] ?? $mailBlocker;
                                $name = $row['name'];
                            @endphp
                            <li class="space-y-1 py-2" wire:key="day-row-{{ $entryId }}" data-testid="day-row-{{ $entryId }}">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="font-mono text-sm text-neutral">{{ $row['position'] }}</span>
                                    <b class="min-w-0 break-words">{{ $row['name'] }}</b>
                                    <x-core::status-badge :tone="$tone" :icon="$icon" :label="$label" class="badge-sm" />
                                </div>
                                <p class="text-sm text-neutral">{{ count($row['groups']) }} {{ count($row['groups']) === 1 ? 'grupo' : 'grupos' }} · <span class="font-mono">{{ $row['hours'] }}</span> h @if ($row['groups'] !== [])· <span class="font-mono text-xs">{{ implode(', ', $row['groups']) }}</span>@endif</p>
                                <p class="flex flex-wrap gap-x-3 text-sm text-neutral" data-testid="day-access-{{ $entryId }}">
                                    @if (! $access['has_user'])
                                        <span>Sin acceso: no tiene usuario</span>
                                    @else
                                        @if ($access['credentials_failed'])
                                            {{-- El detalle del error está en «Correos y colas». --}}
                                            <span class="inline-flex items-center gap-1 font-semibold text-warning" data-testid="day-credentials-failed-{{ $entryId }}"><x-icon name="o-exclamation-triangle" class="h-4 w-4" aria-hidden="true" />El correo de credenciales no salió: vuelve a enviarlas</span>
                                        @elseif ($access['credentials_at'])
                                            <span>Credenciales enviadas el {{ $access['credentials_at']->locale('es')->isoFormat($when) }}</span>
                                        @elseif ($access['invited_at'])
                                            <span>Invitación enviada el {{ $access['invited_at']->locale('es')->isoFormat($when) }}</span>
                                        @endif
                                        @if ($access['login_at'])
                                            <span>Entró el {{ $access['login_at']->locale('es')->isoFormat($when) }}</span>
                                        @else
                                            <span>{{ $access['has_password'] ? 'Todavía no entra' : 'Sin acceso' }}</span>
                                        @endif
                                        @if ($access['must_change'])
                                            <span class="font-semibold text-warning">Falta cambiar su contraseña</span>
                                        @endif
                                    @endif
                                </p>
                                <div class="flex flex-wrap items-center gap-x-1 gap-y-1">
                                    @if ($row['refusals']['extend'] === null)
                                        <x-button label="Dar más tiempo" icon="o-plus-circle" class="btn-ghost btn-sm" wire:click="openExtend('{{ $entryId }}')" spinner="openExtend('{{ $entryId }}')" aria-label="Dar más tiempo a {{ $name }}" data-testid="day-extend-{{ $entryId }}" />
                                    @endif
                                    @if ($row['refusals']['move'] === null)
                                        <x-button label="Cambiar turno" icon="o-clock" class="btn-ghost btn-sm" wire:click="openMove('{{ $entryId }}')" spinner="openMove('{{ $entryId }}')" aria-label="Cambiar turno de {{ $name }}" data-testid="day-move-{{ $entryId }}" />
                                    @endif
                                    @if ($row['refusals']['swap'] === null)
                                        <x-button label="Intercambiar con…" icon="o-arrows-right-left" class="btn-ghost btn-sm" wire:click="openSwap('{{ $entryId }}')" spinner="openSwap('{{ $entryId }}')" aria-label="Intercambiar el turno de {{ $name }}" data-testid="day-swap-{{ $entryId }}" />
                                    @endif
                                    {{-- SEL-33: a quien se le puede cambiar el turno (la misma condición, MoveSelectionTurn::refusal) --}}
                                    @if ($row['refusals']['move'] === null)
                                        <x-button label="Lo carga el jefe" icon="o-user-minus" class="btn-ghost btn-sm" wire:click="askLoadedByHead('{{ $entryId }}')" spinner="askLoadedByHead('{{ $entryId }}')" aria-label="Pasar a {{ $name }} a «Lo carga el jefe»" data-testid="day-head-{{ $entryId }}" />
                                    @endif
                                    @if ($blocker === null && $credentialsOff)
                                        <x-button label="Enviar credenciales" icon="o-key" class="btn-ghost btn-sm" disabled aria-label="Enviar credenciales a {{ $name }}" aria-describedby="credentials-reason-{{ $entryId }}" data-testid="day-credentials-{{ $teacherId }}" />
                                        <x-core::dispatch-off-hint :can-see-log="$canSeeLog" id="credentials-reason-{{ $entryId }}" data-testid="day-credentials-off-{{ $teacherId }}" />
                                    @elseif ($blocker === null)
                                        <x-button label="Enviar credenciales" icon="o-key" class="btn-ghost btn-sm" wire:click="askCredentials('{{ $teacherId }}')" spinner="askCredentials('{{ $teacherId }}')" aria-label="Enviar credenciales a {{ $name }}" data-testid="day-credentials-{{ $teacherId }}" />
                                    @else
                                        <x-button label="Enviar credenciales" icon="o-key" class="btn-ghost btn-sm" disabled aria-label="Enviar credenciales a {{ $name }}" aria-describedby="credentials-reason-{{ $entryId }}" data-testid="day-credentials-{{ $teacherId }}" />
                                        <span id="credentials-reason-{{ $entryId }}" class="text-xs text-neutral">{{ $blocker }}</span>
                                    @endif
                                </div>
                                {{-- Por qué no aplica una acción de turno (de las Actions); con la selección entera de solo lectura lo dice el aviso de arriba --}}
                                @if (! $readOnly && $row['reasons'] !== [])
                                    <p class="text-xs text-neutral" data-testid="day-reasons-{{ $entryId }}">{{ implode(' ', $row['reasons']) }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ol>
    </div>

    {{-- SEL-28: dar más tiempo --}}
    <x-drawer wire:model.live="showExtend" right close-on-escape class="w-full max-w-[480px] p-0!" role="dialog" aria-modal="true" aria-labelledby="extend-turn-title" data-testid="extend-turn-drawer">
        @if ($showExtend && $current)
            <form wire:submit="extend" class="flex min-h-dvh flex-col">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="extend-turn-title" class="text-xl font-bold leading-tight">Dar más tiempo</h2>
                        <p class="mt-1 text-sm text-neutral">{{ $current['name'] }}</p>
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle max-md:h-11 max-md:w-11" @click="close()" aria-label="Cerrar el panel" />
                </header>

                <div class="flex-1 space-y-4 px-5 pt-4 pb-6">
                    <p class="text-sm">Su turno: <span class="font-mono">{{ $current['entry']->slot_starts_at->setTimezone(config('app.timezone'))->format('H:i') }}</span> a <span class="font-mono">{{ $current['entry']->slot_ends_at->setTimezone(config('app.timezone'))->format('H:i') }}</span>.</p>
                    <p class="text-sm text-neutral">Solo se recorre su fin. Los demás turnos se quedan a su hora y pueden encimarse con el suyo: eligen a la vez. Se le avisa su hora nueva por la campana{{ $turnChangeMail ? ' y por correo' : '' }}.</p>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Minutos de más">
                        @foreach ([5, 10, 20] as $add)
                            <x-button :label="'+'.$add.' min'" class="btn-outline max-sm:h-11" wire:click="extend({{ $add }})" spinner="extend({{ $add }})" data-testid="extend-turn-{{ $add }}" />
                        @endforeach
                    </div>
                    <x-input label="Otros minutos" type="number" min="1" max="{{ \App\Modules\Staffing\Actions\Selection\ExtendSelectionTurn::MAX_MINUTES }}" wire:model="minutes" hint="De 1 a {{ \App\Modules\Staffing\Actions\Selection\ExtendSelectionTurn::MAX_MINUTES }}." data-testid="extend-turn-minutes" />
                </div>

                <footer class="flex flex-col-reverse gap-2 border-t border-base-300 px-5 py-3 sm:flex-row sm:justify-end">
                    <x-button label="Volver" class="max-sm:h-11" @click="close()" />
                    <x-button type="submit" label="Dar más tiempo" icon="o-check" class="btn-primary max-sm:h-11" spinner="extend" data-testid="extend-turn-save" />
                </footer>
            </form>
        @endif
    </x-drawer>

    {{-- SEL-25: cambiar el turno --}}
    <x-drawer wire:model.live="showMove" right close-on-escape class="w-full max-w-[480px] p-0!" role="dialog" aria-modal="true" aria-labelledby="day-move-title" data-testid="day-move-drawer">
        @if ($showMove && $current)
            <form wire:submit="moveTurn" class="flex min-h-dvh flex-col">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="day-move-title" class="text-xl font-bold leading-tight">Cambiar turno</h2>
                        <p class="mt-1 text-sm text-neutral">{{ $current['name'] }}</p>
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle max-md:h-11 max-md:w-11" @click="close()" aria-label="Cerrar el panel" />
                </header>

                <div class="flex-1 space-y-4 px-5 pt-4 pb-6">
                    <p class="text-sm">Turno actual: <span class="font-mono">{{ $current['entry']->slot_starts_at->locale('es')->isoFormat('dddd D [de] MMMM, H:mm') }}</span> a <span class="font-mono">{{ $current['entry']->slot_ends_at->format('H:i') }}</span></p>
                    <p class="text-sm text-neutral">El turno nuevo dura {{ $selection->slot_minutes }} minutos; puede encimarse con otro, que se queda a su hora. El docente vuelve a «Espera su turno» y se le avisa de su turno nuevo por la campana{{ $turnChangeMail ? ' y por correo' : '' }}.</p>
                    <div class="grid grid-cols-2 gap-3">
                        <x-input label="Empieza" type="date" wire:model.live="moveOn" data-testid="day-move-on" />
                        <x-input label="A las" type="time" wire:model.live="moveAt" data-testid="day-move-at" />
                    </div>
                    <x-button :label="$day < $today ? 'Lo antes posible' : ($day === $today ? 'Al final de hoy' : 'Al final de este día')" icon="o-forward" class="btn-outline btn-sm max-sm:h-11" wire:click="endOfDay" spinner="endOfDay" data-testid="day-move-end-of-day" />
                    @if ($moveBeforeStart)
                        <p class="flex items-start gap-1 text-sm text-info" data-testid="day-move-before-start"><x-icon name="o-information-circle" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /><span>Es antes del inicio de la selección: la selección empezará a esa hora.</span></p>
                    @endif
                    @if ($moveOverlaps !== [])
                        <p class="flex items-start gap-1 text-sm text-info" data-testid="day-move-overlap"><x-icon name="o-arrows-up-down" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /><span>Se encimaría con el turno de {{ implode(', ', $moveOverlaps) }}. Puedes guardarlo así: eligen a la vez.</span></p>
                    @endif
                </div>

                <footer class="flex flex-col-reverse gap-2 border-t border-base-300 px-5 py-3 sm:flex-row sm:justify-end">
                    <x-button label="Volver" class="max-sm:h-11" @click="close()" />
                    <x-button type="submit" label="Cambiar turno" icon="o-check" class="btn-primary max-sm:h-11" spinner="moveTurn" data-testid="day-move-save" />
                </footer>
            </form>
        @endif
    </x-drawer>

    {{-- SEL-29: intercambiar dos turnos --}}
    <x-drawer wire:model.live="showSwap" right close-on-escape class="w-full max-w-[480px] p-0!" role="dialog" aria-modal="true" aria-labelledby="day-swap-title" data-testid="day-swap-drawer">
        @if ($showSwap && $current)
            <form wire:submit="swap" class="flex min-h-dvh flex-col">
                <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="day-swap-title" class="text-xl font-bold leading-tight">Intercambiar turno</h2>
                        <p class="mt-1 text-sm text-neutral">{{ $current['name'] }} · <span class="font-mono">{{ $current['entry']->slot_starts_at->locale('es')->isoFormat('ddd D, H:mm') }}–{{ $current['entry']->slot_ends_at->format('H:i') }}</span></p>
                    </div>
                    <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle max-md:h-11 max-md:w-11" @click="close()" aria-label="Cerrar el panel" />
                </header>

                <div class="flex-1 space-y-3 px-5 pt-4 pb-6">
                    <p class="text-sm text-neutral">Cada uno se queda con el turno del otro y conserva su lugar. Solo entran quienes todavía no empiezan su turno. A los dos se les avisa.</p>
                    @error('swapWith')<p class="text-sm text-error" data-testid="day-swap-error">{{ $message }}</p>@enderror
                    @forelse ($swapOptions as $option)
                        <label class="flex cursor-pointer items-start gap-3 rounded-box border border-base-300 p-3 has-checked:border-primary" wire:key="swap-{{ $option['entry']->id }}" data-testid="swap-option-{{ $option['entry']->id }}">
                            <input type="radio" name="swap-with" class="radio radio-sm mt-0.5" value="{{ $option['entry']->id }}" wire:model="swapWith" />
                            <span class="min-w-0">
                                <b class="block break-words">{{ $option['name'] }}</b>
                                <span class="font-mono text-sm text-neutral">{{ $option['entry']->slot_starts_at->locale('es')->isoFormat('ddd D, H:mm') }}–{{ $option['entry']->slot_ends_at->format('H:i') }}</span>
                            </span>
                        </label>
                    @empty
                        <p class="text-sm text-neutral">No hay otro docente cuyo turno se pueda intercambiar.</p>
                    @endforelse
                </div>

                <footer class="flex flex-col-reverse gap-2 border-t border-base-300 px-5 py-3 sm:flex-row sm:justify-end">
                    <x-button label="Volver" class="max-sm:h-11" @click="close()" />
                    <x-button type="submit" label="Intercambiar" icon="o-check" class="btn-primary max-sm:h-11" spinner="swap" data-testid="day-swap-save" />
                </footer>
            </form>
        @endif
    </x-drawer>

    {{-- SEL-33: pasar a «Lo carga el jefe» --}}
    <x-modal wire:model="showLoadedByHead" title="¿Pasar a «Lo carga el jefe»?" box-class="max-w-lg" data-testid="head-modal">
        @if ($showLoadedByHead && $current)
            <p><b>{{ $current['name'] }}</b> pierde su turno del <span class="font-mono">{{ $current['entry']->slot_starts_at->locale('es')->isoFormat('dddd D [de] MMMM, H:mm') }}</span> a <span class="font-mono">{{ $current['entry']->slot_ends_at->format('H:i') }}</span> y ya no elige en la orden de selección: sus grupos los asigna la jefatura.</p>
            <p class="mt-2">Conserva los grupos que ya tiene. No se le manda ningún aviso.</p>
            <p class="mt-2 text-sm text-neutral">Deja de salir en «Turnos del día»: su acceso se manda desde su ficha de docente, con «Enviar invitación». El turno se le devuelve desde el monitor, con «Devolver turno».</p>
        @endif
        @error('loadedByHead')
            <x-alert :title="$message" icon="o-x-circle" class="alert-error mt-3" data-testid="head-error" />
        @enderror
        <x-slot:actions>
            <x-button label="Volver" wire:click="$set('showLoadedByHead', false)" />
            @if ($showLoadedByHead && $current)
                <x-button label="Quitar su turno" icon="o-user-minus" class="btn-primary" wire:click="markLoadedByHead" spinner="markLoadedByHead" data-testid="head-confirm" />
            @endif
        </x-slot:actions>
    </x-modal>

    {{-- CF-11: credenciales de un docente --}}
    <x-modal wire:model="showCredentials" title="¿Enviar credenciales?" box-class="max-w-lg" data-testid="credentials-modal">
        @if ($credentialsRow)
            <p>Nexus le pone a <b>{{ $credentialsRow['name'] }}</b> una contraseña temporal y le manda por correo su usuario y esa contraseña. Al entrar tendrá que cambiarla.</p>
            @if ($credentialsRow['access']['email'])
                <p class="mt-2 break-all">Se enviará a {{ $credentialsRow['access']['email'] }}</p>
            @endif
            @if ($credentialsRow['access']['credentials_failed'])
                <x-alert icon="o-exclamation-triangle" class="alert-warning mt-3" title="El correo anterior de credenciales no salió." description="Nadie tiene esa contraseña: estas credenciales la reemplazan. El detalle del error está en «Correos y colas»." data-testid="credentials-previous-failed" />
            @elseif ($credentialsRow['access']['credentials_at'])
                <x-alert icon="o-exclamation-triangle" class="alert-warning mt-3" :title="'Ya se le mandaron credenciales el '.$credentialsRow['access']['credentials_at']->locale('es')->isoFormat($when).'.'" description="Si se las vuelves a enviar, la contraseña de ese correo deja de servir: solo sirve la del correo nuevo." data-testid="credentials-already-sent" />
            @endif
            @if ($credentialsRow['access']['own_password'])
                <x-alert icon="o-exclamation-triangle" class="alert-warning mt-3" title="El docente ya eligió su contraseña" description="Se reemplaza por la temporal: la suya deja de servir y se cierran sus sesiones abiertas." />
            @endif
            <p class="mt-2 text-sm text-neutral">El correo sale de la cola en unos segundos. Si después no se pudiera entregar, la contraseña ya cambió: reenvíalo desde «Correos y colas» o vuelve a enviar credenciales.</p>
        @endif
        @error('credentials')
            <x-alert :title="$message" icon="o-x-circle" class="alert-error mt-3" data-testid="credentials-error" />
        @enderror
        <x-slot:actions>
            <x-button label="Volver" wire:click="$set('showCredentials', false)" />
            @if ($credentialsRow)
                <x-button label="Enviar credenciales" icon="o-paper-airplane" class="btn-primary" wire:click="sendCredentials" spinner="sendCredentials" data-testid="credentials-confirm" />
            @endif
        </x-slot:actions>
    </x-modal>

    {{-- CF-11: credenciales a los del día que nunca han entrado ni las recibieron --}}
    @php
        $toSend = $dayCredentials['to_send'];
        $alreadySent = $dayCredentials['already_sent'];
        $blocked = $dayCredentials['blocked'];
    @endphp
    <x-modal wire:model="showDayCredentials" title="Enviar credenciales a los de este día" box-class="max-w-lg" data-testid="day-credentials-modal">
        @if ($dayResult === null)
            @if ($mailBlocker !== null)
                <x-alert :title="$mailBlocker" icon="o-exclamation-triangle" class="alert-warning" />
            @elseif ($toSend === [])
                <p>No hay a quién enviárselas: los docentes de este día ya entraron a Nexus, ya las recibieron o no tienen usuario.</p>
            @else
                <p>Se les enviarían a {{ count($toSend) }} {{ count($toSend) === 1 ? 'docente' : 'docentes' }} de este día que tienen usuario, nunca han entrado y nunca las recibieron: a cada uno, una contraseña temporal propia a su correo institucional.</p>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($toSend as $row)
                        <li wire:key="to-send-{{ $row['entry']->id }}"><b>{{ $row['name'] }}</b> · <span class="font-mono break-all text-neutral">{{ $row['access']['email'] ?? 'sin correo institucional' }}</span></li>
                    @endforeach
                </ul>
            @endif
            @if ($blocked !== [])
                <p class="mt-3 text-sm">No se les puede enviar:</p>
                <ul class="mt-1 space-y-1 text-sm" data-testid="day-credentials-blocked">
                    @foreach ($blocked as $row)
                        <li wire:key="blocked-{{ $row['entry']->id }}"><b>{{ $row['name'] }}</b>: <span class="text-neutral">{{ $row['access']['blocker'] }}</span></li>
                    @endforeach
                </ul>
            @endif
            @if ($alreadySent !== [])
                <p class="mt-3 text-sm">No se les vuelven a enviar, porque ya las recibieron (la contraseña de ese correo dejaría de servir):</p>
                <ul class="mt-1 space-y-1 text-sm" data-testid="day-credentials-already-sent">
                    @foreach ($alreadySent as $row)
                        <li wire:key="already-sent-{{ $row['entry']->id }}"><b>{{ $row['name'] }}</b> · <span class="text-neutral">el {{ $row['access']['credentials_at']->locale('es')->isoFormat($when) }}</span></li>
                    @endforeach
                </ul>
            @endif
        @else
            <p class="font-semibold" data-testid="day-credentials-result">Se mandaron a la cola {{ $dayResult['sent'] }} de {{ $dayResult['total'] }}.</p>
            @if ($dayResult['failed'] !== [])
                <p class="mt-2 text-sm">No se enviaron (a ellos no les cambió nada):</p>
                <ul class="mt-1 space-y-1 text-sm">
                    @foreach ($dayResult['failed'] as $failure)
                        <li><b>{{ $failure['name'] }}</b>: {{ $failure['reason'] }}</li>
                    @endforeach
                </ul>
            @endif
        @endif
        <x-slot:actions>
            <x-button :label="$dayResult === null ? 'Volver' : 'Cerrar'" wire:click="$set('showDayCredentials', false)" />
            @if ($dayResult === null && $toSend !== [] && $mailBlocker === null)
                <x-button label="Enviar a {{ count($toSend) }}" icon="o-paper-airplane" class="btn-primary" wire:click="sendDayCredentials" spinner="sendDayCredentials" data-testid="day-credentials-all-confirm" />
            @endif
        </x-slot:actions>
    </x-modal>
</div>
