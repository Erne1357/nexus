<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\LoadSnapshot;
use App\Modules\Core\Support\RuleConfig;

/**
 * La configuración de choques que rige a cada carga (RC-05, C9): una carga publicada conserva la foto de su versión
 * vigente (o la de fábrica, si se publicó antes de esta función); una abierta, reabierta o en re-análisis toma la viva.
 * La leen las lecturas que no pasan por el validador (el tablero y «carga actual», HC-23), con el mismo criterio de
 * ScheduleStateQuery::addRuleConfigs.
 */
final class LoadRuleConfigs
{
    /**
     * @param  list<string>  $departmentIds
     * @return array<string, RuleConfig> departamento => configuración que rige a su carga en esa modalidad
     */
    public function forDepartments(string $termId, string $modalityId, array $departmentIds): array
    {
        $live = app(RuleConfig::class);
        $configs = array_fill_keys($departmentIds, $live);

        if ($departmentIds === []) {
            return $configs;
        }

        $published = AcademicLoad::query()->where('term_id', $termId)->where('modality_id', $modalityId)
            ->whereIn('department_id', $departmentIds)->where('status', LoadStatus::Published)
            ->get(['id', 'department_id', 'current_version']);

        if ($published->isEmpty()) {
            return $configs;
        }

        $photos = LoadSnapshot::query()->whereIn('academic_load_id', $published->pluck('id')->all())
            ->get(['academic_load_id', 'version', 'rule_config'])
            ->keyBy(fn (LoadSnapshot $snapshot): string => $snapshot->academic_load_id.'|'.$snapshot->version);

        foreach ($published as $load) {
            $photo = $photos->get($load->id.'|'.$load->current_version)?->rule_config;
            $configs[$load->department_id] = $photo === null ? RuleConfig::factory() : RuleConfig::fromSnapshot($photo);
        }

        return $configs;
    }
}
