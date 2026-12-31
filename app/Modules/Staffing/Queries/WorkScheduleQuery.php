<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\AcademicLoad\Models\OfferSession;
use App\Modules\AcademicLoad\Queries\OfferQuery;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Queries\OrgChartQuery;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherEmploymentRecord;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Queries\TeacherOfferQuery;
use App\Modules\Staffing\Exports\WorkScheduleSheet;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lo que lleva el horario de trabajo de un docente (HT-02, HT-03): su encabezado y un renglón por clase, de la oferta del
 * SII con lo editado después en Nexus (TeacherOfferQuery, OF-03). Lo que Nexus no tiene va vacío.
 *
 * @phpstan-import-type ClassRow from WorkScheduleSheet
 * @phpstan-import-type SheetData from WorkScheduleSheet
 */
final class WorkScheduleQuery
{
    public function __construct(
        private readonly TeacherOfferQuery $teacherOffer,
        private readonly OfferQuery $offer,
        private readonly OrgChartQuery $orgChart,
    ) {}

    /**
     * Null si el periodo no tiene oferta del SII.
     *
     * @return SheetData|null
     */
    public function forTeacher(Teacher $teacher, Term $term): ?array
    {
        $entries = $this->teacherOffer->forTeacher($teacher, $term);

        if ($entries === null) {
            return null;
        }

        $teacher->loadMissing(['employment', 'primaryAdscription.department:id,name']);
        $record = $teacher->employment;
        $root = $this->orgChart->rootId();
        $department = $teacher->primaryAdscription?->department?->name;

        return [
            'fields' => [
                'nombre' => $teacher->name,
                'nombre_firma' => $teacher->name,
                'rfc' => $teacher->rfc,
                'escolaridad' => (string) $record?->studies(),
                'titulado' => $record?->studies_status === TeacherEmploymentRecord::GRADUATED ? 'X' : '',
                'unidad' => $department === null ? '' : 'DEPARTAMENTO DE '.$department,
                'periodo' => (string) preg_replace('/\s+(\d{4})$/', '/$1', $term->name),
                'plazas' => (string) $record?->plaza_keys,
                'tipo_nombramiento' => (string) $record?->appointment_type,
                'horas_nombramiento' => (string) $record?->appointment_hours,
                'tarjeta' => (string) $record?->control_card,
                'ingreso_sep' => (string) $record?->sep_joined_on?->format('d/m/Y'),
                'ingreso_instituto' => (string) $teacher->hired_on?->format('d/m/Y'),
                'fecha_registro' => self::registeredOn($this->offer->updatedAt($term)?->applied_at),
                'director' => $this->orgChart->titularNames([$root])[$root] ?? '',
            ],
            'classes' => collect($entries)
                ->flatMap(fn (array $entry): array => self::rows($entry['class'], $entry['group']))
                ->sortBy([['starts', 'asc'], ['subject', 'asc'], ['group', 'asc']])
                ->values()
                ->all(),
        ];
    }

    /**
     * Los renglones de una clase: uno por salón y, si un día tiene dos bloques separados, otro para el segundo.
     *
     * @return list<ClassRow>
     */
    private static function rows(?OfferGroup $class, ?Group $group): array
    {
        $subject = $group === null ? $class->subject : $group->subject;
        $career = $class?->studyPlan->career;
        $base = [
            'subject' => $subject->name,
            'code' => $class === null ? $subject->code : $class->sii_code,
            'group' => $group === null ? $class->code : $group->code,
            'students' => $class === null ? null : (int) $class->enrolled + (int) $class->parallels->sum('enrolled'),
            'level' => self::level($career),
            'career' => (string) $career?->code,
        ];

        $sessions = $group === null
            ? $class->sessions->map(fn (OfferSession $session): array => [$session->day, $session->starts_at, $session->ends_at, (string) $session->room_code])
            : $group->sessions->map(fn (GroupSession $session): array => [$session->day, $session->starts_at, $session->ends_at, (string) $session->room?->code]);

        $rows = $sessions
            ->map(fn (array $session): array => [$session[0], substr((string) $session[1], 0, 5), substr((string) $session[2], 0, 5), $session[3]])
            ->groupBy(3)
            ->flatMap(fn (Collection $inRoom, int|string $room): array => array_map(
                fn (array $days): array => [...$base, 'room' => (string) $room, 'days' => $days, 'starts' => min(array_column($days, 0))],
                self::layers($inRoom),
            ))
            ->all();

        return $rows === [] ? [[...$base, 'room' => '', 'days' => [], 'starts' => '99:99']] : array_values($rows);
    }

    /**
     * Las sesiones por día, juntando las seguidas; el segundo bloque de un mismo día pasa a otra capa.
     *
     * @param  Collection<int, array{int, string, string, string}>  $sessions
     * @return list<array<int, array{string, string}>>
     */
    private static function layers(Collection $sessions): array
    {
        $layers = [];

        foreach ($sessions->groupBy(0) as $day => $ofDay) {
            $blocks = [];

            foreach ($ofDay->sortBy(1) as [, $start, $end]) {
                $last = array_key_last($blocks);

                if ($last !== null && $blocks[$last][1] >= $start) {
                    $blocks[$last][1] = max($blocks[$last][1], $end);
                } else {
                    $blocks[] = [$start, $end];
                }
            }

            foreach ($blocks as $layer => $block) {
                $layers[$layer][$day] = $block;
            }
        }

        return $layers;
    }

    /** La letra del nivel como la escribe el SII: licenciatura, maestría o doctorado. */
    private static function level(?Career $career): string
    {
        return match (true) {
            $career === null => '',
            Str::startsWith(Str::ascii(mb_strtolower($career->name)), 'doctorado') => 'D',
            Str::startsWith(Str::ascii(mb_strtolower($career->name)), 'maestria') => 'M',
            default => 'L',
        };
    }

    private static function registeredOn(?DateTimeInterface $date): string
    {
        return $date === null ? '' : Str::title(CarbonImmutable::instance($date)->timezone(config('app.timezone'))->locale('es')->isoFormat('DD MMMM [Del] YYYY'));
    }
}
