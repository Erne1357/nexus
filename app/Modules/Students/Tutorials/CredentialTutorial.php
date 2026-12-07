<?php

namespace App\Modules\Students\Tutorials;

use App\Modules\Students\Enums\CredentialRequestStatus;
use App\Modules\Students\Enums\RepositionReason;
use App\Modules\Students\Models\CredentialRequest;
use App\Modules\Students\Queries\StudentCredentialQuery;
use App\Modules\Students\Rules\CredentialRequestRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * El escenario del tutorial «Tu credencial» (TU-02, TU-10): la credencial de Ana Ejemplo, su solicitud y su historial,
 * leídos de `credencial.escenario.json` (datos ficticios) y no de la base. Produce lo mismo que StudentCredentialQuery y
 * CredentialRequestQuery, así que «Mis datos › Credencial» pinta el mismo Blade. El QR es el real del alumno si su
 * credencial está vigente (decisión del usuario, 7 de diciembre de 2026: «Su QR real»); si no la tiene, uno fijo que solo
 * dice que es de ejemplo y no lleva a ninguna credencial.
 *
 * El estado vive en la página (`$tutorialSim`): la etapa de su solicitud (`sin`, `solicitada` o `citada`), si su
 * credencial está vigente, qué pidió y si canceló una. Pedir y cancelar lo cambian aquí, en memoria; nunca llaman una
 * Action ni escriben nada (TU-02).
 *
 * @phpstan-type State array{stage: string, current: bool, reposition: bool, photo: bool, reason: ?string, cancelled: bool}
 */
final class CredentialTutorial
{
    public const string KEY = 'credencial';

    public const array STAGES = ['sin', 'solicitada', 'citada'];

    /**
     * @param  array<string, mixed>  $scenario
     * @param  array{stage: string, current: bool, reposition: bool, photo: bool, reason: ?string, cancelled: bool}  $state
     */
    private function __construct(private array $scenario, private array $state) {}

    /**
     * @return array<string, mixed>
     */
    public static function scenario(): array
    {
        $data = json_decode((string) file_get_contents(__DIR__.'/credencial.escenario.json'), true);
        $errors = is_array($data) ? self::errors($data) : ['No es JSON válido.'];

        if ($errors !== []) {
            throw new InvalidArgumentException('El escenario de la credencial tiene errores: '.implode(' ', $errors));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function errors(array $data): array
    {
        $errors = [];

        foreach (['name', 'control_number', 'career', 'initials', 'status'] as $key) {
            if (! is_string($data['student'][$key] ?? null)) {
                $errors[] = "Falta «student.{$key}».";
            }
        }

        if (RepositionReason::tryFrom((string) ($data['open_request']['reason'] ?? '')) === null) {
            $errors[] = 'La solicitud abierta no tiene un motivo válido.';
        }

        foreach ($data['history'] ?? [] as $index => $row) {
            if (CredentialRequestStatus::tryFrom((string) ($row['status'] ?? '')) === null) {
                $errors[] = 'El renglón '.($index + 1).' del historial no tiene un estado válido.';
            }
        }

        return $errors;
    }

    /**
     * @return array{stage: string, current: bool, reposition: bool, photo: bool, reason: ?string, cancelled: bool}
     */
    public static function initialState(): array
    {
        return ['stage' => 'sin', 'current' => true, 'reposition' => true, 'photo' => false, 'reason' => self::scenario()['open_request']['reason'], 'cancelled' => false];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function of(array $state): self
    {
        $initial = self::initialState();

        return new self(self::scenario(), [
            'stage' => in_array($state['stage'] ?? null, self::STAGES, true) ? $state['stage'] : 'sin',
            'current' => (bool) ($state['current'] ?? true),
            'reposition' => (bool) ($state['reposition'] ?? $initial['reposition']),
            'photo' => (bool) ($state['photo'] ?? $initial['photo']),
            'reason' => RepositionReason::tryFrom((string) ($state['reason'] ?? ''))?->value,
            'cancelled' => (bool) ($state['cancelled'] ?? false),
        ]);
    }

    /**
     * @return array{stage: string, current: bool, reposition: bool, photo: bool, reason: ?string, cancelled: bool}
     */
    public function state(): array
    {
        return $this->state;
    }

    /**
     * La escena de un paso (TU-04): `stage` (sin, solicitada, citada) y `current` (si está vigente; por omisión, sí).
     * Con una etapa con solicitud, es la del escenario: reposición por extravío.
     *
     * @param  array<string, mixed>  $scene
     */
    public function withScene(array $scene): self
    {
        $state = self::initialState();
        $state['stage'] = in_array($scene['stage'] ?? null, self::STAGES, true) ? $scene['stage'] : $this->state['stage'];
        $state['current'] = ($scene['current'] ?? true) !== false;

        return new self($this->scenario, $state);
    }

    /**
     * La credencial como StudentCredentialQuery::of. El QR es el real del alumno (`live_qr`, el id de su credencial) si
     * `$liveQrStudentId` llega, que es cuando su credencial de verdad está vigente; si no, uno fijo de ejemplo (`example_qr`).
     *
     * @return array<string, mixed>
     */
    public function credential(StudentCredentialQuery $credentials, ?string $liveQrStudentId = null): array
    {
        $student = $this->scenario['student'];

        return [
            'id' => self::KEY,
            'name' => $student['name'],
            'control_number' => $student['control_number'],
            'career' => $student['career'],
            'campus' => $student['campus'] ?? '',
            'term' => null,
            'initials' => $student['initials'],
            'status' => $this->state['current'] ? $student['status'] : null,
            'current' => $this->state['current'],
            'has_photo' => false,
            'photo_url' => null,
            ...($liveQrStudentId !== null ? ['live_qr' => $liveQrStudentId] : ['example_qr' => $credentials->qr($this->scenario['qr_text'])]),
        ];
    }

    /**
     * Todas sus solicitudes, la más reciente primero, como CredentialRequestQuery::history: la abierta (si hay), la que
     * canceló en el tutorial y las del escenario. Ninguna está guardada.
     *
     * @return Collection<int, CredentialRequest>
     */
    public function history(): Collection
    {
        $open = $this->scenario['open_request'];
        $rows = collect();

        if ($this->state['stage'] !== 'sin') {
            $rows->push($this->requestModel('ejemplo-abierta', $this->state['stage'] === 'citada' ? CredentialRequestStatus::Citada : CredentialRequestStatus::Solicitada, $this->state['reposition'], $this->state['photo'], $this->state['reason'], $open['requested_at'], [
                'scheduled_at' => $this->state['stage'] === 'citada' ? CarbonImmutable::parse($open['scheduled_at']) : null,
                'place' => $this->state['stage'] === 'citada' ? $open['place'] : null,
            ]));
        }

        if ($this->state['cancelled']) {
            $rows->push($this->requestModel('ejemplo-cancelada', CredentialRequestStatus::Cancelada, true, false, $open['reason'], $open['requested_at']));
        }

        foreach ($this->scenario['history'] as $index => $row) {
            $rows->push($this->requestModel('ejemplo-'.$index, CredentialRequestStatus::from($row['status']), (bool) $row['reposition'], (bool) $row['photo'], $row['reason'] ?? null, $row['requested_at'], [
                'rejection_reason' => $row['rejection_reason'] ?? null,
            ]));
        }

        return $rows;
    }

    /**
     * CO-07 en el ejemplo: con una solicitud abierta de reposición, «Ya tienes una abierta.» (el mensaje de la regla).
     *
     * @return array{reposition: ?string, photo: ?string}
     */
    public function availability(): array
    {
        $open = $this->state['stage'] !== 'sin';

        return [
            'reposition' => $open && $this->state['reposition'] ? CredentialRequestRules::OPEN_MESSAGE : null,
            'photo' => $open && $this->state['photo'] ? CredentialRequestRules::OPEN_MESSAGE : null,
        ];
    }

    /**
     * Pedir en memoria (CO-07, CO-12): algo que pedir, sin otra abierta del mismo tipo y, para la reposición, el motivo.
     */
    public function request(bool $reposition, bool $photo, ?string $reason): self
    {
        if (! $reposition && ! $photo) {
            throw ValidationException::withMessages(['request' => 'Elige qué necesitas.']);
        }

        if ($this->state['stage'] !== 'sin') {
            throw ValidationException::withMessages(['request' => CredentialRequestRules::OPEN_MESSAGE]);
        }

        if ($reposition && RepositionReason::tryFrom((string) $reason) === null) {
            throw ValidationException::withMessages(['request' => 'Elige el motivo de la reposición.']);
        }

        return new self($this->scenario, ['stage' => 'solicitada', 'current' => $this->state['current'], 'reposition' => $reposition, 'photo' => $photo, 'reason' => $reposition ? $reason : null, 'cancelled' => $this->state['cancelled']]);
    }

    /**
     * Cancelar en memoria (CO-S2): solo la abierta y solo mientras está solicitada.
     */
    public function cancel(string $id): self
    {
        if ($id !== 'ejemplo-abierta' || $this->state['stage'] !== 'solicitada') {
            throw ValidationException::withMessages(['request' => 'No se puede cancelar una solicitud '.($this->state['stage'] === 'citada' ? 'Citada' : 'cerrada').'.']);
        }

        return new self($this->scenario, ['stage' => 'sin', 'cancelled' => true] + $this->state);
    }

    /**
     * Una solicitud de ejemplo, sin guardar.
     *
     * @param  array<string, mixed>  $extra
     */
    private function requestModel(string $id, CredentialRequestStatus $status, bool $reposition, bool $photo, ?string $reason, string $requestedAt, array $extra = []): CredentialRequest
    {
        return (new CredentialRequest)->forceFill([
            'id' => $id,
            'status' => $status,
            'wants_reposition' => $reposition,
            'wants_photo' => $photo,
            'reposition_reason' => $reposition && $reason !== null ? RepositionReason::from($reason) : null,
            'requested_at' => CarbonImmutable::parse($requestedAt),
            ...$extra,
        ]);
    }
}
