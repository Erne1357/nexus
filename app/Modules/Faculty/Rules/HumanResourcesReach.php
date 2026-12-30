<?php

namespace App\Modules\Faculty\Rules;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\OrgTree;
use App\Modules\Core\Authorization\Target;
use App\Modules\Faculty\Enums\FacultyPermission;

/**
 * Si alcanza `$permission` sobre el departamento `$departmentId` (CV25): porque lo cubre por su unidad o porque lo tiene
 * por Recursos Humanos, que no cubre a ningún departamento académico en el organigrama y alcanza a todos con
 * `faculty.teacher.view_all`. A la Subdirección `view_all` no le abre los departamentos de fuera de su subárbol.
 */
final class HumanResourcesReach
{
    public function __construct(private readonly OrgTree $orgTree) {}

    public function covers(Actor $scope, FacultyPermission $permission, string $departmentId): bool
    {
        if ($scope->allows($permission, Target::of(unit: $departmentId))) {
            return true;
        }

        $humanResources = $this->orgTree->idOf(OrgTree::HUMAN_RESOURCES);

        return $humanResources !== null
            && $scope->allows(FacultyPermission::TeacherViewAll)
            && $scope->allows($permission, Target::of(unit: $humanResources));
    }
}
