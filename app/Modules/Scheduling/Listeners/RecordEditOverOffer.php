<?php

namespace App\Modules\Scheduling\Listeners;

use App\Modules\Scheduling\Actions\RecordOfferEdit;
use App\Modules\Scheduling\Events\GroupCancelled;
use App\Modules\Scheduling\Events\GroupScheduleChanged;
use App\Modules\Scheduling\Events\GroupTeacherChanged;

/**
 * OF-03: cambiar en Nexus el horario, el salón o el docente de un grupo, o cancelarlo, se refleja en lo que ve el docente
 * aunque su carga salga del SII. Un cambio solo de lugares no.
 */
final class RecordEditOverOffer
{
    public function __construct(private readonly RecordOfferEdit $record) {}

    public function handle(GroupScheduleChanged|GroupTeacherChanged|GroupCancelled $event): void
    {
        if ($event instanceof GroupScheduleChanged && $event->seatsOnly) {
            return;
        }

        $this->record->handle($event->group);
    }
}
