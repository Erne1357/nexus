<?php

namespace App\Modules\Staffing\Notifications;

use App\Modules\CatalogValidation\Queries\HeadMailAddressQuery;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\NexusNotification;
use App\Modules\Core\Notifications\RoutesMailAddress;
use App\Modules\Core\Notifications\SentByHand;
use App\Modules\Staffing\Rules\SelectionMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;

/**
 * Base de los avisos de la orden de selección (tarea 1.33, diseño 6.9, SEL-09): van por la campana y por el correo
 * institucional, con la regla de ChangeAlternativeNotice (RA-06 y CV11, HeadMailAddressQuery: el institucional de su
 * ficha de docente o, si no tiene, el de su usuario si es institucional; nunca el personal, y a una cuenta dada de baja
 * no le llega correo). Sin dirección, solo la campana. Los avisos al docente de la cola (SelectionTeacherNotice) caen
 * además a su correo personal si no tiene institucional (SEL-15); el de pendientes al jefe y al JPD, no.
 *
 * Salen de la cola solo después del commit (ShouldQueueAfterCommit): el reloj (AdvanceSelections) y la cancelación avisan
 * dentro de su transacción, y si se revierte no sale nada. La campana se guarda al confirmar (conexión `sync`); el correo
 * va por la cola (Microsoft Graph, unos 25 por minuto). No son avisos de la carga (AcademicLoadNotice): llevan a
 * «Oferta», que siempre se ve, así que el correo sale aunque el admin tenga oculta la carga académica.
 *
 * SEL-24: el correo de todos ellos sale solo con «Correos automáticos del orden de selección» encendido (SelectionMail);
 * se decide en via(), al mandar el aviso, así que lo que se mandó apagado no se reenvía al encenderlo. Un aviso que alguien
 * manda a propósito (SentByHand, CE-03; la corrección de acceso de SEL-32) no es automático y sí lleva correo.
 */
abstract class SelectionNotice extends NexusNotification implements RoutesMailAddress, ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * La selección que manda el aviso, guardada en la campana como `data.selection_id` (ofSelection()), para que
     * ResetSelectionToDraft borre solo las campanas de esa selección. Protegida y con valor por omisión: un aviso en cola
     * de antes se lee igual, sin id.
     */
    protected ?string $sentBySelection = null;

    public function ofSelection(string $selectionId): static
    {
        $this->sentBySelection = $selectionId;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [...parent::toDatabase($notifiable), ...($this->sentBySelection === null ? [] : ['selection_id' => $this->sentBySelection])];
    }

    /**
     * Los canales de toda la familia, también los del aviso de puesto (CE-02, positionChannels()): ninguna hija los
     * cambia. SEL-24: con `staffing.selection_mail_automatic` apagado se quita el correo y la campana queda igual.
     *
     * @return list<string>
     */
    final public function via(object $notifiable): array
    {
        $channels = $this->positionChannels() ?? match (true) {
            $notifiable instanceof AnonymousNotifiable => ['mail'],
            $notifiable instanceof User && $this->mailAddressFor($notifiable) !== null => ['database', 'mail'],
            default => ['database'],
        };

        // SEL-24 apaga el correo automático; uno que alguien manda a propósito (SentByHand, CE-03) sale igual.
        $byHand = $this instanceof SentByHand && $this->sentByHand();

        return SelectionMail::automatic() || $byHand ? $channels : array_values(array_diff($channels, ['mail']));
    }

    public function mailAddressFor(User $user): ?string
    {
        return $user->is_active ? app(HeadMailAddressQuery::class)->for($user) : null;
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /**
     * El saludo del correo, con el nombre si es un usuario.
     */
    protected static function greetingFor(object $notifiable): string
    {
        return $notifiable instanceof User ? "Hola, {$notifiable->name}" : 'Hola';
    }
}
