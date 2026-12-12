{{--
    El drawer «Información» de un envío (1.162): qué lo dispara y con qué botones, cuándo, a quién y a qué correo, qué pasa
    si está apagado, sus reglas, un ejemplo de asunto, el último envío y quién cambió el interruptor. Espera $info
    (`dispatch`, `enabled`, `lastSentAt`, `sentLast30Days`, `updatedBy`, `updatedAt`); `close()` es del x-drawer.
--}}
@php
    $dispatch = $info['dispatch'];
    $heading = 'text-[11.5px] font-medium uppercase tracking-[0.09em] text-neutral';
    $tone = match ($dispatch->kind) {
        \App\Modules\Core\Mail\Dispatch\MailDispatchKind::Manual => 'neutral',
        \App\Modules\Core\Mail\Dispatch\MailDispatchKind::Automatic => 'info',
        \App\Modules\Core\Mail\Dispatch\MailDispatchKind::Scheduled => 'warning',
    };
@endphp
<div class="flex min-h-dvh flex-col" data-testid="dispatch-info">
    <header class="flex items-start gap-3 border-b border-base-300 py-4 ps-5 pe-3">
        <div class="min-w-0 flex-1">
            <h2 id="dispatch-info-title" class="text-xl font-bold leading-tight">{{ $dispatch->name }}</h2>
            <div class="mt-2 flex flex-wrap gap-2">
                <x-core::status-badge :tone="$tone" :label="$dispatch->kind->label()" icon="" />
                <x-core::status-badge :tone="$info['enabled'] ? 'success' : 'neutral'" :label="$info['enabled'] ? 'Encendido' : 'Apagado'" icon="" data-testid="info-state" />
            </div>
        </div>
        <x-button icon="o-x-mark" class="btn-ghost btn-sm btn-circle" @click="close()" aria-label="Cerrar el panel" />
    </header>

    <div class="flex-1 space-y-5 px-5 pt-4 pb-8">
        <section class="space-y-1" aria-labelledby="info-trigger">
            <h3 id="info-trigger" class="{{ $heading }}">Qué lo dispara</h3>
            <p>{{ $dispatch->trigger }}</p>
            @if ($dispatch->buttons !== [])
                <ul class="list-inside list-disc text-sm text-neutral">
                    @foreach ($dispatch->buttons as $button)
                        <li>Botón «{{ $button }}»</li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="space-y-1" aria-labelledby="info-when">
            <h3 id="info-when" class="{{ $heading }}">Cuándo</h3>
            <p>{{ $dispatch->kind->label() }}@if ($dispatch->schedule) · {{ $dispatch->schedule }}@endif</p>
        </section>

        <section class="space-y-1" aria-labelledby="info-to">
            <h3 id="info-to" class="{{ $heading }}">A quién y a qué correo</h3>
            <p>{{ $dispatch->recipients }}</p>
        </section>

        <section class="space-y-1" aria-labelledby="info-off">
            <h3 id="info-off" class="{{ $heading }}">Si está apagado</h3>
            <p class="rounded-box bg-warning/15 px-3 py-2.5 text-sm">{{ $dispatch->whenOff }}</p>
        </section>

        @if ($dispatch->rules !== [])
            <section class="space-y-1" aria-labelledby="info-rules">
                <h3 id="info-rules" class="{{ $heading }}">Reglas</h3>
                <p class="flex flex-wrap gap-1.5">
                    @foreach ($dispatch->rules as $rule)
                        <span class="rounded border border-base-300 bg-base-200 px-1.5 py-0.5 font-mono text-xs">{{ $rule }}</span>
                    @endforeach
                </p>
            </section>
        @endif

        @if ($dispatch->subject)
            <section class="space-y-1" aria-labelledby="info-subject">
                <h3 id="info-subject" class="{{ $heading }}">Ejemplo de asunto</h3>
                <p class="font-mono text-sm">{{ $dispatch->subject }}</p>
            </section>
        @endif

        <section class="space-y-1" aria-labelledby="info-last">
            <h3 id="info-last" class="{{ $heading }}">Último envío</h3>
            <p class="tabular-nums" data-testid="info-last-sent">
                @if ($info['lastSentAt'])
                    {{ $info['lastSentAt']->translatedFormat('j M Y · H:i') }} · {{ $info['sentLast30Days'] }} en 30 días
                @else
                    Nunca
                @endif
            </p>
        </section>

        <p class="border-t border-base-300 pt-3 text-sm text-neutral" data-testid="info-changed">
            @if ($info['updatedAt'])
                Lo cambió {{ $info['updatedBy'] ?? 'un usuario que ya no está' }} el {{ $info['updatedAt']->translatedFormat('j M Y · H:i') }}
            @else
                Sin cambios: apagado desde el inicio
            @endif
        </p>
    </div>
</div>
