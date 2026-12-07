<?php

namespace App\Modules\Staffing\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Actions\SyncScheduleConflicts;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\RankTermGroups;
use App\Modules\Staffing\Actions\RefreshTeacherTermLoads;
use App\Modules\Staffing\Models\StaffingRanking;
use App\Modules\Staffing\Models\TeacherTermLoad;
use Illuminate\Support\Facades\DB;

/**
 * `staffing.recompute_term` (paquetes de datos, ADR-0042): que las tablas derivadas del periodo estén al día después de
 * las demás operaciones del paquete, en el momento y sin la cola: la carga por docente (`teacher_term_loads`, como
 * `staffing:teacher-loads`), el ranking docente (como `staffing:rank`) y los choques de cada modalidad con grupos (como
 * `scheduling:recompute-conflicts`). Son tablas derivadas: no dejan bitácora.
 *
 * El estado deseado es «al día»: si el recálculo no cambia ninguna fila (fuera de su hora de cálculo) ni abre o resuelve
 * choques, la operación dice «sin cambios», así repetir el paquete da «sin cambios» en todo.
 */
final class RecomputeTerm implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(
        private readonly RefreshTeacherTermLoads $loads,
        private readonly RankTermGroups $rank,
        private readonly SyncScheduleConflicts $conflicts,
    ) {}

    public static function type(): string
    {
        return 'staffing.recompute_term';
    }

    public static function summary(): string
    {
        return 'Recalcula la carga por docente, el ranking docente y los choques de un periodo (va al final del paquete).';
    }

    public static function rules(): array
    {
        return ['periodo' => ['required', 'string']];
    }

    public function prepare(array $fields): PreparedOperation
    {
        return new readonly class($this->loads, $this->rank, $this->conflicts, $this->term($fields['periodo'])) implements PreparedOperation
        {
            public function __construct(
                private RefreshTeacherTermLoads $loads,
                private RankTermGroups $rank,
                private SyncScheduleConflicts $conflicts,
                private Term $term,
            ) {}

            public function apply(User $actor): OperationOutcome
            {
                $before = $this->fingerprint();

                $teachers = $this->loads->handle($this->term);
                $groups = $this->rank->handle($this->term);
                $opened = 0;
                $resolved = 0;
                $modalities = Modality::query()->whereIn('id', Group::query()->where('term_id', $this->term->id)->select('modality_id'))->orderBy('code')->get();

                foreach ($modalities as $modality) {
                    $counts = $this->conflicts->handle($this->term, $modality);
                    $opened += $counts['opened'];
                    $resolved += $counts['resolved'];
                }

                $line = "carga de {$teachers} docentes, ranking de {$groups} grupos y choques de {$modalities->count()} modalidades ({$opened} nuevos, {$resolved} resueltos)";

                return $opened === 0 && $resolved === 0 && $this->fingerprint() === $before
                    ? OperationOutcome::unchanged("{$this->term->code} ya estaba al día: {$line}")
                    : OperationOutcome::changed("Recalcula {$this->term->code}: {$line}");
            }

            /**
             * Una huella de la carga por docente y del ranking del periodo, sin ids ni horas de cálculo.
             */
            private function fingerprint(): string
            {
                $hash = fn (string $table, string $order): string => (string) DB::table($table)
                    ->where('term_id', $this->term->id)
                    ->selectRaw("md5(coalesce(string_agg((to_jsonb({$table}) - array['id', 'computed_at', 'created_at', 'updated_at'])::text, ',' order by {$order}), '')) as hash")
                    ->value('hash');

                return $hash((new TeacherTermLoad)->getTable(), 'teacher_id').$hash((new StaffingRanking)->getTable(), 'group_id, teacher_id');
            }
        };
    }
}
