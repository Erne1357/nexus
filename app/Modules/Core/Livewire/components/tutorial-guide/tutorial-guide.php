<?php

use App\Modules\Core\Actions\RecordTutorialProgress;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\TutorialStatus;
use App\Modules\Core\Tutorials\Tutorial;
use App\Modules\Core\Tutorials\TutorialRealCard;
use App\Modules\Core\Tutorials\TutorialRegistry;
use App\Modules\Core\Tutorials\TutorialScript;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * El recorrido de un tutorial (TU-02 a TU-04, TU-07; diseño de tutoriales del 7 de diciembre de 2026, estilo B «Guía
 * acoplada» con foco). Va en el layout y solo se pinta en la pantalla de un tutorial abierta con `?tutorial=<llave>` por
 * quien lo puede abrir (TutorialRegistry::opens); si no, no pinta nada y la pantalla queda como siempre.
 *
 * Lleva la franja «Modo tutorial · datos de ejemplo · Salir», la guía (en computadora, acoplada a la derecha con la lista
 * de pasos; en celular y tableta, una hoja abajo que se pliega) y el foco sobre el elemento del paso. Los pasos salen del
 * JSON del tutorial (TutorialScript), filtrados por el perfil del usuario (docente o alumno). Lo mueve el componente
 * Alpine `nexusTutorial` (resources/js/tutorial.js), que le pide a la página su escena (`tutorialScene`). Aquí solo se
 * guarda el avance (RecordTutorialProgress): empezado al abrirlo, terminado al acabarlo (TU-05).
 */
new class extends Component
{
    #[Locked]
    public string $key = '';

    /** @var array<string, mixed> */
    #[Locked]
    public array $config = [];

    /**
     * `$tutorial` y `$route` salen de la petición de la página (el layout no los pasa; las pruebas sí).
     */
    public function mount(Actor $context, TutorialRegistry $registry, ?string $tutorial = null, ?string $route = null): void
    {
        $key = $tutorial ?? request()->query('tutorial');
        $route ??= request()->route()?->getName();
        $tutorial = is_string($key) && is_string($route) ? $registry->opens($context, $key, $route) : null;

        if ($tutorial === null) {
            return;
        }

        $script = TutorialScript::load($tutorial->script);
        $variant = TutorialRegistry::profilesOf($context)[0] ?? null;

        $this->key = $tutorial->key;
        $this->config = [
            'key' => $tutorial->key,
            'title' => $script->title(),
            'who' => $script->who(),
            'example' => $script->example(),
            'steps' => $script->steps($variant),
            'real' => $this->realCard($tutorial, $context),
            'exit' => route($tutorial->route),
        ];
    }

    /**
     * TU-05: el recorrido avisa que empezó (al abrirse) o que terminó (con «Terminar el tutorial»), y en qué paso. Sin
     * volver a pintar: el morph borraría la posición del foco que pone nexusTutorial.
     */
    #[Renderless]
    public function record(string $status, int $step, Actor $context, TutorialRegistry $registry, RecordTutorialProgress $action): void
    {
        $user = $context->user() ?? abort(403);
        abort_if($this->key === '' || $registry->opens($context, $this->key) === null, 403);
        $status = TutorialStatus::tryFrom($status);
        abort_unless(in_array($status, [TutorialStatus::Started, TutorialStatus::Completed], true), 422);

        $action->handle($user, $this->key, $status, max(1, min($step, count($this->config['steps'] ?? []))));
    }

    /**
     * Lo real del usuario junto al ejemplo (TU-07), o la línea de cuando aún no lo tiene; null si el tutorial no lleva.
     *
     * @return array{card: ?array<string, mixed>, pending: string}|null
     */
    private function realCard(Tutorial $tutorial, Actor $context): ?array
    {
        if ($tutorial->realCard === null || $context->user() === null) {
            return null;
        }

        $resolver = app($tutorial->realCard);
        assert($resolver instanceof TutorialRealCard);

        return ['card' => $resolver->for($context->user()), 'pending' => $resolver->pendingText()];
    }
};
