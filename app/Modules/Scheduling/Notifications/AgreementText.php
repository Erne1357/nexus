<?php

namespace App\Modules\Scheduling\Notifications;

use App\Modules\AcademicLoad\Enums\AgreementKind;
use App\Modules\AcademicLoad\Enums\AgreementStatus;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Scheduling\Validation\Minutes;

/**
 * El renglón que resume un acuerdo en un aviso («LC-201 · Lun 9:00–11:00» o «5 lugares de ISC») y los parámetros con
 * los que el aviso abre Acuerdos.
 */
final class AgreementText
{
    /** Los días de «Lu Ma Mi Ju 13:00–14:00». */
    private const array DAYS = [1 => 'Lu', 2 => 'Ma', 3 => 'Mi', 4 => 'Ju', 5 => 'Vi', 6 => 'Sá'];

    public static function summary(InterdepartmentalAgreement $agreement): string
    {
        $agreement->loadMissing(['room' => fn ($room) => $room->withTrashed(), 'career' => fn ($career) => $career->withTrashed()]);

        if ($agreement->kind === AgreementKind::RoomLoan) {
            $day = Minutes::dayLabel((int) $agreement->day, short: true);

            return "{$agreement->room?->code} · {$day} ".Minutes::labelOf($agreement->starts_at).'–'.Minutes::labelOf($agreement->ends_at);
        }

        return $agreement->max_seats.($agreement->max_seats === 1 ? ' lugar' : ' lugares')." de {$agreement->career?->code}";
    }

    /**
     * El préstamo con todos los días de su solicitud (D9): «LC-201 · Lu Ma Mi Ju 13:00–14:00». Sin `request_id`, o con un
     * solo día, es `summary()`.
     */
    public static function requestSummary(InterdepartmentalAgreement $agreement): string
    {
        if ($agreement->kind !== AgreementKind::RoomLoan || $agreement->request_id === null) {
            return self::summary($agreement);
        }

        $agreement->loadMissing(['room' => fn ($room) => $room->withTrashed()]);
        $days = InterdepartmentalAgreement::query()->where('request_id', $agreement->request_id)->where('room_id', $agreement->room_id)->where('status', AgreementStatus::Proposed->value)->orderBy('day')->orderBy('starts_at')->get();

        return "{$agreement->room?->code} · ".self::when($days->map(fn (InterdepartmentalAgreement $day): array => [
            'day' => (int) $day->day, 'hours' => Minutes::labelOf($day->starts_at).'–'.Minutes::labelOf($day->ends_at),
        ])->all());
    }

    /**
     * Los días de una solicitud para leerlos: «Lu Ma Mi Ju 13:00–14:00»; los días con las mismas horas van juntos y, si las
     * horas difieren, un trozo por horas separados por « · ». Con un solo día, «Lun 9:00–11:00».
     *
     * @param  list<array{day: int, hours: string}>  $slots
     */
    public static function when(array $slots): string
    {
        if (count($slots) === 1) {
            return Minutes::dayLabel($slots[0]['day'], short: true).' '.$slots[0]['hours'];
        }

        $byHours = [];

        foreach ($slots as $slot) {
            $byHours[$slot['hours']][] = self::DAYS[$slot['day']] ?? Minutes::dayLabel($slot['day'], short: true);
        }

        return collect($byHours)->map(fn (array $days, string $hours): string => implode(' ', array_unique($days)).' '.$hours)->implode(' · ');
    }

    /**
     * Con qué abre el aviso la pantalla Acuerdos: el acuerdo y, si es un préstamo de salón, su campus como filtro de la
     * pantalla (`?campus=`, MS14); la modalidad la pone OpenNotification desde `modalityId`. El campus va como parámetro
     * de la pantalla y no como `campusId` del aviso, que es alcance: quien lo recibe decide en toda su modalidad (M12) y
     * lo abre aunque su nombramiento sea de otro campus.
     *
     * @return array{acuerdo: string, campus?: string}
     */
    public static function parameters(InterdepartmentalAgreement $agreement): array
    {
        if ($agreement->kind !== AgreementKind::RoomLoan) {
            return ['acuerdo' => $agreement->getKey()];
        }

        $agreement->loadMissing(['campus' => fn ($campus) => $campus->withTrashed()]);

        return ['acuerdo' => $agreement->getKey(), ...($agreement->campus === null ? [] : ['campus' => $agreement->campus->code])];
    }
}
