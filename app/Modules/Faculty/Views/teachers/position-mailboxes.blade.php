{{--
    Correos de los puestos que ocupa el docente (CE-02), de solo lectura: son aparte de su correo institucional propio
    (AC-06) y de su correo personal. Se capturan en Configuración › «Buzones de puesto», no aquí.
--}}
<div class="space-y-1" data-testid="position-mailboxes">
    <p class="text-sm font-medium">Correo del puesto</p>
    @forelse ($mailboxes as $mailbox)
        <p class="text-sm"><span class="font-mono">{{ $mailbox['email'] }}</span> <span class="text-neutral">· {{ $mailbox['label'] }}</span></p>
    @empty
        <p class="text-sm text-neutral">No ocupa un puesto con buzón.</p>
    @endforelse
    <p class="text-xs text-neutral">Los avisos de su puesto llegan ahí, no a su correo institucional propio.</p>
</div>
