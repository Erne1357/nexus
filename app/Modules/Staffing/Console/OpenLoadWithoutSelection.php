<?php

namespace App\Modules\Staffing\Console;

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Actions\Transitions\OpenLoadForSelection;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Queries\LoadsOfDepartmentQuery;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SEL-20, carga definitiva sin orden de selección (tarea 1.92): abre a Asignación la carga de un departamento, periodo y
 * modalidad y, como la selección por omisión (SEL-11), las de otros departamentos con grupos de sus carreras, con la misma transición de SEL-11 (OpenLoadForSelection), sin publicar ninguna selección. Desde entonces la
 * Oferta (HC-17) la muestra a los docentes del departamento. Con `--dry-run` dice el cambio y cuenta los grupos sin escribir.
 *
 *     docker compose exec app php artisan academic-load:open-without-selection 20271 --department=110600 --modality=PRES --user=<admin> --dry-run --no-interaction
 */
final class OpenLoadWithoutSelection extends Command
{
    public const string REASON = 'Carga definitiva, sin orden de selección';

    protected $signature = 'academic-load:open-without-selection {term : Clave del periodo} {--department= : Clave del departamento} {--modality=PRES : Clave de la modalidad} {--user= : Username (obligatorio) a nombre de quien se registra la transición} {--dry-run : Lista cada carga (estado y grupos) sin escribir}';

    protected $description = 'Abre a asignación la carga de un departamento y las de otros con grupos de sus carreras, sin publicar una orden de selección, para que la Oferta la muestre a sus docentes';

    public function handle(OpenLoadForSelection $open, LoadsOfDepartmentQuery $loadsOf): int
    {
        $term = Term::query()->where('code', $this->argument('term'))->first();
        $department = Department::query()->where('code', $this->option('department'))->first();
        $modality = Modality::query()->where('code', $this->option('modality'))->first();

        foreach ([[$term, 'periodo', $this->argument('term')], [$department, 'departamento', $this->option('department')], [$modality, 'modalidad', $this->option('modality')]] as [$model, $label, $value]) {
            if ($model === null) {
                $this->error("No existe el {$label} {$value}.");

                return self::FAILURE;
            }
        }

        $username = (string) $this->option('user');
        $actor = $username === '' ? null : User::query()->where('username', $username)->first();

        if ($actor === null) {
            $this->error('Indica con --user el username de un usuario que exista.');

            return self::FAILURE;
        }

        $own = AcademicLoad::query()->where('term_id', $term->id)->where('department_id', $department->id)->where('modality_id', $modality->id)->exists();

        if (! $own) {
            $this->error("No existe la carga de {$department->name} en {$modality->code} para el periodo {$term->code}.");

            return self::FAILURE;
        }

        /** @var Collection<int, AcademicLoad> $loads */
        $loads = $loadsOf->handle($term, $modality, $department)->with('department')->get()->sortBy(fn (AcademicLoad $load): string => $load->department_id === $department->id ? '0' : '1'.$load->department->name)->values();

        $blocked = $loads->first(fn (AcademicLoad $load): bool => $load->status !== LoadStatus::Staffing && ! $load->status->opensForSelection());

        if ($blocked !== null) {
            $this->error("La carga de {$blocked->department->name} {$blocked->status->predicate()}: no puede abrirse a la asignación. No se abrió ninguna.");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $this->info(($dry ? 'Simulacro, no se escribió nada. ' : '').'Cargas incluidas (la del departamento y las de otros con grupos de sus carreras, SEL-11):');
        $opened = 0;

        foreach ($loads as $load) {
            $groups = Group::query()->active()->where('term_id', $term->id)->where('modality_id', $modality->id)->where('department_id', $load->department_id)->count();
            $this->line("  {$load->department->code} {$load->department->name}: {$load->status->label()} -> Asignación, {$groups} grupos no cancelados".($load->status === LoadStatus::Staffing ? ' (ya estaba, no cambia)' : ''));
            $opened += $load->status === LoadStatus::Staffing ? 0 : 1;
        }

        if ($dry) {
            return self::SUCCESS;
        }

        if ($opened === 0) {
            $this->info('Todas ya están en Asignación; no se cambió nada.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(fn () => $loads->each(fn (AcademicLoad $load) => $open->handle($load, $actor, self::REASON)));
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage().' No se abrió ninguna.');

            return self::FAILURE;
        }

        $this->info("Se abrieron {$opened} cargas a Asignación. La Oferta ya las muestra a los docentes de cada departamento.");
        $this->line("Para que la Oferta traiga lugares: php artisan staffing:teacher-loads {$term->code} y php artisan staffing:rank {$term->code} --modality={$modality->code}");

        return self::SUCCESS;
    }
}
