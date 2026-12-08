<?php

use App\Modules\Core\Actions\RecordTutorialProgress;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\TutorialStatus;
use App\Modules\Core\Queries\TutorialProgressQuery;
use App\Modules\Core\Tutorials\Tutorial;
use App\Modules\Core\Tutorials\TutorialRealCard;
use App\Modules\Core\Tutorials\TutorialRegistry;
use App\Modules\Core\Tutorials\TutorialScript;
use Livewire\Component;

/**
 * El aviso del primer ingreso (TU-06; maqueta «modal centrado», elegida el 7 de diciembre de 2026): va en el layout y sale
 * en la primera pantalla que abra el docente o el alumno, hasta que lo responda; nunca dentro de un tutorial (`?tutorial=`). Lleva la liebre, los tutoriales de su perfil (la presentación primero) y
 * «Ahora no»; al docente con turno en una orden publicada le dice el suyo (TU-07). Responderlo de cualquier forma
 * (empezar un tutorial, «Ahora no» o cerrarlo) lo guarda en el avance con la llave `invitacion` y ya no vuelve.
 */
new class extends Component
{
    public bool $show = false;

    /** La sesión recuerda a quién ya le respondió el aviso, para no consultar el avance en cada página. */
    public const string ANSWERED_SESSION_KEY = 'tutorials.invitation_answered';

    public function mount(Actor $context, TutorialRegistry $registry, TutorialProgressQuery $progress): void
    {
        $user = $context->user();

        // Va en el layout de toda página: primero lo barato. Sin perfil de tutorial (TU-06) no se consulta nada.
        if ($user === null || ! config('nexus.tutorial_invitation') || request()->query('tutorial') !== null || TutorialRegistry::profilesOf($context) === []) {
            return;
        }

        if ($this->answeredInSession($user->getKey())) {
            return;
        }

        if ($progress->invitationAnswered($user)) {
            $this->rememberAnswered($user->getKey());

            return;
        }

        $this->show = $registry->invitationFor($context) !== [];
    }

    /**
     * Cerrarlo con la equis, Escape o fuera del modal cuenta como «Ahora no».
     */
    public function updatedShow(bool $value): void
    {
        if (! $value) {
            $this->dismiss(app(Actor::class), app(RecordTutorialProgress::class));
        }
    }

    /**
     * «Ahora no» o cerrarlo: no vuelve (TU-06).
     */
    public function dismiss(Actor $context, RecordTutorialProgress $action): void
    {
        $user = $context->user() ?? abort(403);
        $action->handle($user, TutorialRegistry::INVITATION, TutorialStatus::Dismissed);
        $this->rememberAnswered($user->getKey());
        $this->show = false;
    }

    /**
     * Empieza uno de los tutoriales que le ofrece: el aviso queda respondido y la pantalla se abre en modo tutorial.
     */
    public function start(string $key, Actor $context, TutorialRegistry $registry, RecordTutorialProgress $action): void
    {
        $user = $context->user() ?? abort(403);
        $tutorial = collect($registry->invitationFor($context))->first(fn (Tutorial $tutorial): bool => $tutorial->key === $key) ?? abort(403);
        $action->handle($user, TutorialRegistry::INVITATION, TutorialStatus::Started);
        $this->rememberAnswered($user->getKey());
        $this->show = false;
        $this->redirect($tutorial->url());
    }

    private function answeredInSession(string $userId): bool
    {
        return session(self::ANSWERED_SESSION_KEY) === $userId;
    }

    private function rememberAnswered(string $userId): void
    {
        session([self::ANSWERED_SESSION_KEY => $userId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(Actor $context, TutorialRegistry $registry): array
    {
        if (! $this->show) {
            return ['tutorials' => [], 'turn' => null];
        }

        $variant = TutorialRegistry::profilesOf($context)[0] ?? null;
        $offered = $registry->invitationFor($context);
        $turn = null;

        foreach ($offered as $tutorial) {
            if ($tutorial->realCard !== null && $context->user() !== null) {
                $resolver = app($tutorial->realCard);
                assert($resolver instanceof TutorialRealCard);
                $card = $resolver->for($context->user());
                $turn ??= $card === null ? null : ['value' => $card['value'], 'tutorial' => $tutorial->title];
            }
        }

        return [
            'tutorials' => array_map(fn (Tutorial $tutorial): array => [
                'key' => $tutorial->key,
                'title' => $tutorial->title,
                'summary' => $tutorial->summary,
                'icon' => $tutorial->icon,
                'primary' => $tutorial->primary,
                'steps' => count(TutorialScript::load($tutorial->script)->steps($variant)),
            ], $offered),
            'turn' => $turn,
        ];
    }
};
