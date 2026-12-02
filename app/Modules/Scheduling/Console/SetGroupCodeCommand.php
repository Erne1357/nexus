<?php

namespace App\Modules\Scheduling\Console;

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Actions\SetGroupCode;
use App\Modules\Scheduling\Models\Group;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Le pone nombre propio a un grupo (SetGroupCode, GN-01). El grupo se identifica por periodo, modalidad, campus, materia
 * (`subjects.code`), plan (`study_plans.code`) y su clave actual; si no es exactamente uno, no escribe. Con `--dry-run`
 * solo dice qué haría.
 */
final class SetGroupCodeCommand extends Command
{
    protected $signature = 'scheduling:set-group-code {--term=20271 : Clave del periodo} {--campus=C1 : Clave del campus} {--modality=PRES : Clave de la modalidad} {--subject= : Clave de la materia en Nexus} {--plan= : Clave del plan de estudios} {--code= : Clave actual del grupo} {--to= : Clave nueva (mayúsculas y dígitos, 1 a 6)} {--user= : Username a nombre de quien se registra la bitácora} {--dry-run : Dice qué haría sin escribir}';

    protected $description = 'Le pone nombre propio a un grupo (la clave ya no se recalcula por la hora)';

    public function handle(SetGroupCode $set): int
    {
        $term = Term::query()->where('code', $this->option('term'))->first();
        $campus = Campus::query()->where('code', $this->option('campus'))->first();
        $modality = Modality::query()->where('code', $this->option('modality'))->first();

        foreach ([[$term, 'periodo', 'term'], [$campus, 'campus', 'campus'], [$modality, 'modalidad', 'modality']] as [$model, $label, $option]) {
            if ($model === null) {
                $this->error("No existe el {$label} {$this->option($option)}.");

                return self::FAILURE;
            }
        }

        foreach (['subject' => '--subject', 'plan' => '--plan', 'code' => '--code', 'to' => '--to'] as $option => $flag) {
            if ((string) $this->option($option) === '') {
                $this->error("Indica {$flag}.");

                return self::FAILURE;
            }
        }

        $actor = (string) $this->option('user') === '' ? null : User::query()->where('username', $this->option('user'))->first();

        if ($actor === null) {
            $this->error('Indica con --user el username de un usuario que exista.');

            return self::FAILURE;
        }

        $groups = Group::query()->active()
            ->where('term_id', $term->id)->where('modality_id', $modality->id)->where('campus_id', $campus->id)
            ->where('code', (string) $this->option('code'))
            ->whereHas('subject', fn ($query) => $query->where('code', $this->option('subject')))
            ->whereHas('studyPlan', fn ($query) => $query->where('code', $this->option('plan')))
            ->get();

        if ($groups->count() !== 1) {
            $this->error("Se esperaba exactamente un grupo y hay {$groups->count()}: no se escribió nada.");

            return self::FAILURE;
        }

        $group = $groups->first();
        $to = (string) $this->option('to');

        if ((bool) $this->option('dry-run')) {
            $this->info("Simulacro, no se escribió nada. El grupo {$group->code} quedaría con el nombre {$to}.");

            return self::SUCCESS;
        }

        try {
            $set->handle($group, $to, $actor);
        } catch (ValidationException $exception) {
            $this->error($exception->validator->errors()->first());

            return self::FAILURE;
        }

        $this->info("El grupo {$this->option('code')} quedó con el nombre {$to}.");

        return self::SUCCESS;
    }
}
