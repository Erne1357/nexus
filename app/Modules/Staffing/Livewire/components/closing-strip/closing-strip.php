<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Staffing\Queries\ClosingStripQuery;
use App\Modules\Staffing\Queries\LoadClosingQuery;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * La franja de «Validar la carga» del departamento (tarea 1.130): cómo va el cierre y los enlaces a «Cierre de la carga»,
 * «Carga por docente», «Revisar por docente» (VC-07), «Orden de selección» y «Re-análisis de la carga», que el menú
 * enfocado del jefe (MN-09) no trae.
 * Todo sale de ClosingStripQuery. Se carga en diferido porque la cuenta del cierre corre el validador; la carga la elige
 * la página y el navegador no la cambia.
 */
new class extends Component
{
    #[Locked]
    public ?string $loadId = null;

    /**
     * Lo que se ve mientras llega la cuenta.
     */
    public function placeholder(): string
    {
        return <<<'HTML'
            <div class="h-14 animate-pulse rounded-box border border-base-300 bg-base-200" data-testid="closing-strip-placeholder" aria-hidden="true"></div>
            HTML;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(Actor $context, ClosingStripQuery $strips, LoadClosingQuery $loads): array
    {
        $strip = $this->loadId === null ? null : $strips->of($context, $loads->findOrFail($this->loadId));

        return ['strip' => $strip === null || ($strip['links'] === [] && $strip['summary'] === null && $strip['note'] === null) ? null : $strip];
    }
};
