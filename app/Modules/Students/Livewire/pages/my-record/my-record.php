<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Tutorials\TutorialRegistry;
use App\Modules\Students\Actions\CancelCredentialRequest;
use App\Modules\Students\Actions\RequestCredential;
use App\Modules\Students\Enums\RepositionReason;
use App\Modules\Students\Enums\StudentsPermission;
use App\Modules\Students\Models\CredentialRequest;
use App\Modules\Students\Queries\CredentialRequestQuery;
use App\Modules\Students\Queries\MyRecordQuery;
use App\Modules\Students\Queries\StudentCredentialQuery;
use App\Modules\Students\Queries\StudentRecordQuery;
use App\Modules\Students\Rules\CredentialRequestRules;
use App\Modules\Students\Tutorials\CredentialTutorial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * «Mis datos» del alumno (AC-15, supuesto por confirmar): mientras no haya pantallas de alumno (R3), su portada mínima
 * con sus datos escolares (número de control, carrera, plan, campus, semestre y estatus) y su acceso: su usuario, su
 * correo institucional y si sigue con el NIP del SII, con el enlace para cambiar su contraseña (cambiar el NIP es obligatorio,
 * AC-12). Tiene cuatro pestañas, con `?tab=`: «Mis datos» (por omisión), «Retícula» y «Kárdex» (solo lectura, con las
 * cifras arriba de ambas; tarea 1.42) y «Credencial» (su credencial de alumno). `?tab=perfil`, de los enlaces viejos, abre «Retícula». Solo lectura y solo de lo suyo: el permiso personal `students.my_record.view`, que solo tiene el alumno.
 *
 * **Modo tutorial** (TU-02, TU-10; diseño de tutoriales del 7 de diciembre de 2026): con `?tutorial=credencial` y el
 * permiso de «Mis datos» (TutorialRegistry::opens), la pestaña «Credencial» es la de Ana Ejemplo, leída de
 * CredentialTutorial y no de la base. Pedir y cancelar se simulan sobre `$tutorialSim`, en memoria: nunca llaman una
 * Action ni escriben nada. Sin `?tutorial` la pantalla es la de siempre; en «Credencial» va «¿Cómo funciona?» (TU-08).
 */
new #[Title('Mis datos')] class extends Component
{
    use Toast;

    /** 'datos', 'reticula', 'kardex' o 'credencial'; 'perfil' (enlaces viejos) abre la retícula; va en la URL y otro valor muestra «Mis datos». */
    #[Url]
    public mixed $tab = 'datos';

    /** `?tutorial=credencial`: la pestaña «Credencial» en modo tutorial (TU-02); '' la de siempre. */
    #[Url(as: 'tutorial', except: '')]
    public string $tutorial = '';

    /**
     * El estado del ejemplo en modo tutorial (CredentialTutorial::state); vacío fuera del modo tutorial.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $tutorialSim = [];

    /** El drawer «Solicitar» de la pestaña «Credencial» (CO-07) y sus dos casillas. */
    public bool $showRequest = false;

    public bool $wantsReposition = false;

    public bool $wantsPhoto = false;

    /** CO-12: el motivo de la reposición (valor de `RepositionReason`) y las dos respuestas del SIISAE ('si' o 'no'). */
    public ?string $repositionReason = null;

    public ?string $siisaePhotoVisible = null;

    public ?string $siisaeDataCorrect = null;

    /** CO-12: la casilla de la foto la marcó el cuestionario (no el alumno), para desmarcarla si cambia su respuesta. */
    public bool $photoAutoChecked = false;

    public function mount(Actor $context): void
    {
        abort_unless($context->allowsAny(StudentsPermission::MyRecordView), 403);

        // TU-03: el modo tutorial solo con el tutorial de esta pantalla y quien lo puede abrir; si no, la de siempre.
        $opens = $this->tutorial === CredentialTutorial::KEY && app(TutorialRegistry::class)->opens($context, $this->tutorial, 'students.my-record') !== null;
        $this->tutorial = $opens ? $this->tutorial : '';
        $this->tutorialSim = $opens ? CredentialTutorial::initialState() : [];
        $this->updatedTab();
    }

    public function updatedTab(): void
    {
        $this->tab = match (true) {
            $this->inTutorial() => 'credencial',
            ! is_string($this->tab) => 'datos',
            $this->tab === 'perfil' => 'reticula',
            in_array($this->tab, ['reticula', 'kardex', 'credencial'], true) => $this->tab,
            default => 'datos',
        };
    }

    public function updatedWantsReposition(): void
    {
        if (! $this->wantsReposition) {
            $this->reset('repositionReason', 'siisaePhotoVisible', 'siisaeDataCorrect');
        }

        $this->syncAutoPhoto();
    }

    public function updatedSiisaePhotoVisible(): void
    {
        $this->syncAutoPhoto();
    }

    /**
     * CO-12: «No» a ver su foto en el SIISAE marca la foto (la casilla va bloqueada); al cambiar la respuesta o quitar la
     * reposición, se desmarca solo si la había marcado el cuestionario. Si la foto no está disponible no se marca.
     */
    private function syncAutoPhoto(): void
    {
        $locks = $this->wantsReposition && $this->siisaePhotoVisible === 'no';

        if ($locks && ! $this->wantsPhoto && $this->photoAvailable()) {
            $this->wantsPhoto = true;
            $this->photoAutoChecked = true;
        } elseif (! $locks && $this->photoAutoChecked) {
            $this->wantsPhoto = false;
            $this->photoAutoChecked = false;
        }
    }

    private function photoAvailable(): bool
    {
        if ($this->inTutorial()) {
            return CredentialTutorial::of($this->tutorialSim)->availability()['photo'] === null;
        }

        $user = auth()->user();
        $student = $user !== null ? app(MyRecordQuery::class)->for($user) : null;

        return $student !== null && CredentialRequestRules::availability($student, CarbonImmutable::now())['photo'] === null;
    }

    /**
     * CO-07: pide lo que marcó en el drawer. Las reglas (credencial vigente, una abierta por tipo, plazos) las valida la Action.
     */
    public function requestCredential(Actor $context, RequestCredential $request, MyRecordQuery $records): void
    {
        if ($this->inTutorial()) {
            $this->simulate(fn (CredentialTutorial $scenario): CredentialTutorial => $scenario->request($this->wantsReposition, $this->wantsPhoto, $this->repositionReason), 'Pediste tu solicitud (ejemplo)');

            return;
        }

        $user = $context->user();
        $student = $user !== null ? $records->for($user) : null;
        abort_if($student === null, 403);
        Gate::authorize('create', [CredentialRequest::class, $student]);

        $request->handle(
            $student,
            $this->wantsReposition,
            $this->wantsPhoto,
            $user,
            $this->repositionReason,
            $this->siisaePhotoVisible === null ? null : $this->siisaePhotoVisible === 'si',
            $this->siisaeDataCorrect === null ? null : $this->siisaeDataCorrect === 'si',
        );

        $this->reset('wantsReposition', 'wantsPhoto', 'showRequest', 'repositionReason', 'siisaePhotoVisible', 'siisaeDataCorrect', 'photoAutoChecked');
    }

    /**
     * CO-S2: cancela una solicitud suya abierta mientras está solicitada. El id se busca solo entre las abiertas del propio
     * alumno; otro id o una que no está abierta da 404, y la Policy exige que siga solicitada.
     */
    public function cancelRequest(string $id, Actor $context, CancelCredentialRequest $cancel, MyRecordQuery $records, CredentialRequestQuery $requests): void
    {
        if ($this->inTutorial()) {
            $this->simulate(fn (CredentialTutorial $scenario): CredentialTutorial => $scenario->cancel($id), 'Cancelaste tu solicitud (ejemplo)');

            return;
        }

        $user = $context->user();
        $student = $user !== null ? $records->for($user) : null;
        abort_if($student === null, 403);

        $open = $requests->history($student)->first(fn (CredentialRequest $request): bool => $request->status->isOpen() && $request->getKey() === $id);
        abort_if($open === null, 404);
        Gate::authorize('cancel', $open);

        $cancel->handle($open, $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(Actor $context, MyRecordQuery $records, StudentRecordQuery $profiles, StudentCredentialQuery $credentials, CredentialRequestQuery $requests, TutorialRegistry $tutorials): array
    {
        $user = $context->user();
        abort_unless($user !== null && $context->allows(StudentsPermission::MyRecordView, Target::ownedBy((string) $user->getKey())), 403);

        if ($this->inTutorial()) {
            return $this->tutorialView($context, $records, $credentials);
        }

        $student = $records->for($user);

        $onCredentialTab = $student !== null && $this->tab === 'credencial';
        $history = $onCredentialTab ? $requests->history($student) : null;

        return [
            'student' => $student,
            'requests' => $history,
            'openRequests' => $history?->filter(fn (CredentialRequest $request): bool => $request->status->isOpen())->values(),
            'reasons' => RepositionReason::cases(),
            'availability' => $onCredentialTab ? CredentialRequestRules::availability($student, CarbonImmutable::now()) : null,
            'record' => $student !== null && in_array($this->tab, ['reticula', 'kardex'], true) ? $profiles->forStudent($student) : null,
            'credential' => $student !== null && $this->tab === 'credencial' ? $credentials->of($context, $student) : null,
            'username' => $user->username,
            'email' => $user->email,
            'usesSiiNip' => $user->password_origin === PasswordOrigin::SiiNip,
            'tutorialMode' => false,
            // TU-08: «¿Cómo funciona?» junto al título en «Credencial», para quien puede abrir el tutorial.
            'tutorialChip' => $this->tab === 'credencial' ? $tutorials->opens($context, CredentialTutorial::KEY, 'students.my-record')?->url() : null,
        ];
    }

    /**
     * La escena de un paso del tutorial (TU-04): la etapa de su solicitud y si su credencial está vigente
     * (CredentialTutorial::withScene), qué cara de la credencial se ve (`back`), y si el drawer «Solicitar» está abierto
     * (`request`), con un ejemplo contestado (`fill`). Fuera del modo tutorial no hace nada.
     *
     * @param  array<string, mixed>  $scene
     */
    public function tutorialScene(array $scene): void
    {
        if (! $this->inTutorial()) {
            return;
        }

        $this->tutorialSim = CredentialTutorial::of($this->tutorialSim)->withScene($scene)->state();
        $this->tab = 'credencial';
        $this->reset('wantsReposition', 'wantsPhoto', 'repositionReason', 'siisaePhotoVisible', 'siisaeDataCorrect', 'photoAutoChecked');
        $this->resetValidation();
        $this->showRequest = ($scene['request'] ?? false) === true;

        if (($scene['fill'] ?? false) === true) {
            $this->wantsReposition = true;
            $this->repositionReason = 'lost_not_santander';
            $this->siisaePhotoVisible = 'si';
            $this->siisaeDataCorrect = 'si';
        }

        $this->dispatch('tutorial-card', back: ($scene['back'] ?? false) === true);
    }

    private function inTutorial(): bool
    {
        return $this->tutorial === CredentialTutorial::KEY && $this->tutorialSim !== [];
    }

    /**
     * Pedir o cancelar en el ejemplo (TU-02): las reglas en memoria; nada se guarda.
     *
     * @param  Closure(CredentialTutorial): CredentialTutorial  $change
     */
    private function simulate(Closure $change, string $done): void
    {
        $this->resetValidation();

        try {
            $this->tutorialSim = $change(CredentialTutorial::of($this->tutorialSim))->state();
        } catch (ValidationException $e) {
            $this->addError('request', collect($e->errors())->flatten()->first());

            return;
        }

        $this->reset('wantsReposition', 'wantsPhoto', 'showRequest', 'repositionReason', 'siisaePhotoVisible', 'siisaeDataCorrect', 'photoAutoChecked');
        $this->success($done, 'Es un tutorial: no se guardó nada.', timeout: 2000);
    }

    /**
     * Lo que pinta «Credencial» en modo tutorial: la de Ana Ejemplo, todo de CredentialTutorial, salvo el QR, que es el
     * real del alumno si su credencial está vigente (decisión del usuario, 7 de diciembre de 2026).
     *
     * @return array<string, mixed>
     */
    private function tutorialView(Actor $context, MyRecordQuery $records, StudentCredentialQuery $credentials): array
    {
        $scenario = CredentialTutorial::of($this->tutorialSim);
        $user = $context->user();
        $student = $user !== null ? $records->for($user) : null;
        $real = $student !== null ? $credentials->of($context, $student) : null;
        $history = $scenario->history();

        return [
            'student' => null,
            'requests' => $history,
            'openRequests' => $history->filter(fn (CredentialRequest $request): bool => $request->status->isOpen())->values(),
            'reasons' => RepositionReason::cases(),
            'availability' => $scenario->availability(),
            'record' => null,
            'credential' => $scenario->credential($credentials, ($real['current'] ?? false) === true ? (string) $real['id'] : null),
            'username' => '',
            'email' => null,
            'usesSiiNip' => false,
            'tutorialMode' => true,
            'tutorialChip' => null,
        ];
    }
};
