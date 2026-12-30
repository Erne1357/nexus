<?php

use App\Modules\Academic\Enums\AcademicPermission;
use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\CatalogValidation\Enums\CatalogValidationPermission;
use App\Modules\Core\Authorization\Dimension;
use App\Modules\Core\Authorization\Permission;
use App\Modules\Core\Authorization\PermissionRegistry;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Demand\Enums\DemandPermission;
use App\Modules\Facilities\Enums\FacilitiesPermission;
use App\Modules\Faculty\Enums\FacultyPermission;
use App\Modules\Imports\Enums\ImportsPermission;
use App\Modules\Scheduling\Enums\SchedulingPermission;
use App\Modules\Solver\Enums\SolverPermission;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Students\Enums\StudentsPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Authorization\FakePermission;
use Tests\Support\Authorization\CampusBoundWrites;

/*
| Spec §7.1 (Autorización por permisos): un nombramiento con una dimensión vacía cubre cualquier valor, así que un
| permiso sobre un recurso con `campus_id` que no declara `Dimension::Campus` se concedería "en todos los campus"
| aunque el puesto sea de uno. Esta prueba lo impide (§14) y fija D4 a D6 del plan 3.P9 y la excepción RV (revisiones sin campus):
| D4: `core.term.open` declaraba campus y desde M4 declara modalidad (`term_openings` ya no tiene campus); D5:
| `core.assignment.*` (salvo `core.assignment.view`, que también tiene el directivo, AZ-03: D6) e `imports.batch.*`, solo del admin; D6: `catalog_validation.progress.*`, solo de puestos de todo
| el Tec; RV: `catalog_validation.review.*` sin campus ni modalidad (`core.term.manage_calendar` dejó de ser excepción: `term_stages` ya no tiene campus, M4).
| AZ-S17 (MS6): solo los permisos de modalityLevelPermissions() se acotan por la modalidad en lugar del campus; uno nuevo
| sobre algo con campus declara el campus. Las tablas con `modality_id` piden la dimensión modalidad, salvo D5 y D6
| (`core.term.manage_calendar`: `term_stages.modality_id` nulo es el calendario general).
*/

/**
 * Recurso (`modulo.recurso`) o clave completa de un permiso -> tabla que lo respalda.
 *
 * Nota: `academic.career.update` también escribe `career_campus` (careers.php, toggleOffering, vía SetCareerOffering),
 * con el campus que elige la pantalla. Hoy es solo del admin; el día que se conceda a otro puesto, esa oferta por
 * campus necesita su propio permiso con la dimensión campus.
 *
 * @return array<string, string>
 */
function dimensionTables(): array
{
    return [
        'core.campus' => 'campuses',
        'core.modality' => 'modalities',
        'core.term' => 'terms',
        'core.term.open' => 'term_openings',
        'core.term.manage_calendar' => 'term_stages',
        // Los roles y los permisos de los puestos (1.22-A) son de toda la instalación: sin campus ni modalidad.
        'core.authz' => 'permission_sets',
        'core.assignment' => 'role_assignments',
        'core.org_unit' => 'org_units',
        'core.user' => 'users',
        // Los de correos y colas (1.22-G) no llevan campus: el registro de correos y los trabajos fallidos son de toda la instalación.
        'core.mail' => 'mail_log',
        // Los permisos de parámetros, avisos y atajos (1.22-E y F) no llevan campus: son de toda la instalación.
        'core.login_notice' => 'login_notices',
        'core.login_shortcut' => 'login_shortcuts',
        // Las fotos del personal (CO-01) son de las cuentas, que no llevan campus ni modalidad.
        'core.staff_photo' => 'users',
        // Nombrar al personal de área (CO-02) es sobre la unidad destino: el nombramiento de `personal` nunca lleva campus
        // ni modalidad (RoleAssignmentRules los rechaza), así que no se acota por ellos.
        'core.unit_staff' => 'org_units',
        'core.setting' => 'settings',
        'core.rule' => 'rule_settings',
        'core.guideline' => 'rule_settings',
        'demand.setting' => 'settings',
        'solver.setting' => 'settings',
        // La bitácora (1.22-D) es de toda la instalación: no lleva campus.
        'core.activity' => 'activity_log',
        'core.queue' => 'failed_jobs',
        // Ver en el menú lo no disponible depende del periodo activo (MN-02), no de un recurso con campus.
        'core.navigation' => 'terms',
        // El interruptor de la carga académica (MN-05) es un parámetro global de toda la instalación: no lleva campus.
        'core.academic_load' => 'settings',
        'core.access' => 'settings',
        'academic.department' => 'departments',
        'academic.career' => 'careers',
        'academic.subject' => 'subjects',
        // Las equivalencias de materias (EXP-03, tarea 1.118) son de toda la institución: las configura el admin.
        'academic.subject_equivalences' => 'subject_equivalences',
        'academic.study_plan' => 'study_plans',
        'academic.placement' => 'study_plan_subject_pendings',
        'facilities.building' => 'buildings',
        'facilities.room' => 'rooms',
        'facilities.map' => 'map_elements',
        'faculty.teacher' => 'teachers',
        'faculty.teacher_qualification' => 'teacher_subject_qualifications',
        'faculty.teacher_department' => 'teacher_departments',
        'faculty.teacher_user' => 'users',
        'imports.batch' => 'import_batches',
        'students.student' => 'students',
        'students.credential_request' => 'credential_requests',
        // Las fotos de los alumnos (CO-06) son de Comunicación y Difusión y valen en todo el Tec sobre cualquier alumno: no se
        // acotan por su campus ni su modalidad, como las del personal; la dimensión es la unidad.
        'students.photo' => 'users',
        'catalog_validation.review' => 'catalog_reviews',
        'catalog_validation.progress' => 'catalog_reviews',
        'academic_load.load' => 'academic_loads',
        'academic_load.proposal' => 'career_proposals',
        'academic_load.proposal_review' => 'proposal_reviews',
        'academic_load.agreement' => 'interdepartmental_agreements',
        // «Demanda por materia» (5.7) compara la proyección con lo pedido: su tabla con campus es la proyección.
        'academic_load.demand' => 'demand_forecasts',
        'academic_load.forecast_evaluation' => 'forecast_evaluations',
        // La oferta del SII (1.231) es de todo el Tec: una subida no lleva campus.
        'academic_load.offer_upload' => 'offer_uploads',
        'scheduling.schedule' => 'groups',
        'scheduling.group' => 'groups',
        'scheduling.session' => 'group_sessions',
        'scheduling.room' => 'group_sessions',
        'scheduling.quota' => 'group_quotas',
        'scheduling.parallels' => 'groups',
        'staffing.ranking' => 'staffing_rankings',
        'staffing.teacher' => 'group_teacher_assignments',
        'staffing.teacher_load' => 'teacher_term_loads',
        'staffing.honorarios' => 'teacher_extra_hours_decisions',
        'staffing.load_validation' => 'load_validations',
        'staffing.change_request' => 'change_requests',
        'staffing.selection' => 'staffing_selections',
        'solver.department_run' => 'solver_runs',
        'solver.career_run' => 'solver_runs',
    ];
}

/**
 * Permisos que, sobre una tabla con `campus_id`, pueden no declarar campus, con su motivo (D5, D6 y RV).
 *
 * @return array<string, string>
 */
function dimensionExceptions(): array
{
    $admin = 'D5: solo del admin, que cubre todo; si se concede a otro puesto hay que decidir sus dimensiones en ese PR.';
    $noCampus = 'RV: las revisiones de catálogos son del departamento en todo el Tec, sin campus ni modalidad (AZ-S17, supuesto por confirmar); `catalog_reviews.campus_id` siempre es nulo (CHECK) y, si el permiso declarara el campus, un nombramiento con campus nunca cubriría una revisión sin campus.';
    $tec = 'D6: solo de puestos de todo el Tec (hoy la Subdirección y el directivo, AZ-03); el panel o tablero abarca todos los campus.';
    $people = 'D6: «Personas y puestos» es del admin y, de solo lectura, del directivo, que lee en todo el Tec (AZ-03): la lista abarca los nombramientos de todos los campus.';

    return [
        'core.assignment.view' => $people,
        'core.assignment.appoint' => $admin,
        'core.assignment.end' => $admin,
        'imports.batch.view' => $admin,
        'imports.batch.create' => $admin,
        'imports.batch.apply' => $admin,
        'academic_load.forecast_evaluation.view' => $tec,
        'academic_load.forecast_evaluation.run' => $tec,
        'catalog_validation.progress.view' => $tec,
        'catalog_validation.progress.remind' => $tec,
        'catalog_validation.review.open' => $admin,
        'catalog_validation.review.view' => $noCampus,
        'catalog_validation.review.resolve_flag' => $noCampus,
        'catalog_validation.review.correct' => $noCampus,
        'catalog_validation.review.validate' => $noCampus,
        'catalog_validation.review.reopen' => $noCampus,
        'catalog_validation.review.flag' => $noCampus,
    ];
}

/**
 * Los puestos que no se acotan por campus ni por dimensión en los permisos de gestión: el admin cubre todo, la
 * Subdirección es de todo el Tec y el directivo lee en todo el Tec (AZ-03, solo permisos de lectura). Se escribe a mano:
 * derivarla de "no tiene campus_id" exentaría al jefe y al docente.
 *
 * @return list<Role>
 */
function dimensionWholeTecRoles(): array
{
    return [Role::Directivo, Role::Subdireccion];
}

function dimensionTableFor(Permission $permission): ?string
{
    $parts = explode('.', $permission->value);

    return dimensionTables()[$permission->value] ?? dimensionTables()[$parts[0].'.'.$parts[1]] ?? null;
}

function dimensionHasCampus(Permission $permission): bool
{
    return in_array(Dimension::Campus, $permission->dimensions(), true);
}

/**
 * AZ-S17 (MS6): los permisos que, sobre una tabla con `campus_id`, se acotan por la modalidad en lugar del campus, con
 * su motivo. Lista explícita: un permiso nuevo sobre algo con campus declara el campus salvo que se agregue aquí.
 *
 * @return array<string, string>
 */
function modalityLevelPermissions(): array
{
    return [
        'scheduling.schedule.view' => 'MS6: los horarios se leen a nivel de modalidad; el campus es un filtro de la pantalla.',
        'scheduling.parallels.arrange' => 'Tarea 8.8: el jefe del departamento que imparte arma los paralelos de toda su modalidad, de cualquier campus, como decide los acuerdos (M12).',
        'academic_load.agreement.view' => 'MS6: los acuerdos se leen a nivel de modalidad, del departamento que pide o del que decide.',
        'academic_load.agreement.decide' => 'M12: el jefe decide los acuerdos de toda la modalidad de su departamento, de cualquier campus.',
        'academic_load.demand.view_department' => 'Tarea 5.7: «Demanda por materia» es de todo el Tec, con una insignia por campus; se lee a nivel de modalidad.',
        'academic_load.demand.view_career' => 'Tarea 5.7: la lente de carrera es de todo el Tec, como la propuesta de la carrera (M7); se lee a nivel de modalidad.',
    ];
}

/**
 * Si el permiso se acota por la modalidad en lugar del campus (modalityLevelPermissions): declara la modalidad y su
 * tabla la tiene. Lo que escribe algo con campus (CampusBoundWrites) nunca está en la lista.
 */
function dimensionBoundsByModality(Permission $permission, string $table): bool
{
    return isset(modalityLevelPermissions()[$permission->value])
        && in_array(Dimension::Modality, $permission->dimensions(), true)
        && Schema::hasColumn($table, 'modality_id');
}

/**
 * Permisos que, sobre una tabla con `modality_id`, pueden no declarar la modalidad, con su motivo.
 *
 * @return array<string, string>
 */
function modalityDimensionExceptions(): array
{
    $admin = 'D5: solo del admin, que cubre todo; si se concede a otro puesto hay que decidir sus dimensiones en ese PR.';
    $tec = 'D6: solo de puestos de todo el Tec (hoy la Subdirección y el directivo, AZ-03), que cubren todas las modalidades; `term_stages.modality_id` nulo es el calendario general del periodo, que no es de ninguna modalidad (M4).';
    $people = 'D6: «Personas y puestos» es del admin y, de solo lectura, del directivo, que lee en todo el Tec (AZ-03): la lista abarca los nombramientos de todas las modalidades.';

    return [
        'core.assignment.view' => $people,
        'core.assignment.appoint' => $admin,
        'core.assignment.end' => $admin,
        'core.term.manage_calendar' => $tec,
        'academic_load.forecast_evaluation.view' => $tec,
        'academic_load.forecast_evaluation.run' => $tec,
    ];
}

/**
 * Concesiones (puesto, permiso) cuyo permiso no declara ninguna dimensión que el puesto lleve en su nombramiento:
 * ahí el nombramiento tendría esa dimensión vacía y cubriría cualquier valor (§7.1).
 *
 * @return list<string>
 */
function dimensionUncoveredGrants(PermissionRegistry $registry): array
{
    $found = [];

    foreach ($registry->permissions() as $permission) {
        if ($permission->isPersonal()) {
            continue;
        }

        foreach ($registry->rolesGranting($permission) as $role) {
            if (in_array($role, dimensionWholeTecRoles(), true)) {
                continue;
            }

            $declared = array_map(fn (Dimension $dimension): string => $dimension->column(), $permission->dimensions());

            if (array_intersect($declared, $role->scopeColumns()) === []) {
                $found[] = "{$role->value} → {$permission->value}";
            }
        }
    }

    return $found;
}

$enums = [
    CorePermission::class,
    AcademicPermission::class,
    FacilitiesPermission::class,
    FacultyPermission::class,
    StudentsPermission::class,
    ImportsPermission::class,
    CatalogValidationPermission::class,
    AcademicLoadPermission::class,
    DemandPermission::class,
    SchedulingPermission::class,
    SolverPermission::class,
    StaffingPermission::class,
];

it('la prueba revisa los enums de permisos de todos los módulos', function () use ($enums) {
    $classes = array_values(array_unique(array_map(
        fn (Permission $permission): string => $permission::class,
        app(PermissionRegistry::class)->permissions(),
    )));
    sort($classes);
    $expected = $enums;
    sort($expected);

    expect($classes)->toBe($expected);
});

it('spec §7.1: ningún permiso del módulo sobre un recurso con campus_id omite la dimensión campus', function (string $enum) {
    $problems = [];

    foreach ($enum::cases() as $permission) {
        if ($permission->isPersonal()) {
            continue;
        }

        $table = dimensionTableFor($permission);

        if ($table === null || ! Schema::hasTable($table)) {
            $problems[] = "{$permission->value}: sin tabla en el mapa o la tabla no existe";

            continue;
        }

        if (Schema::hasColumn($table, 'campus_id') && ! dimensionHasCampus($permission) && ! dimensionBoundsByModality($permission, $table) && ! isset(dimensionExceptions()[$permission->value])) {
            $problems[] = "{$permission->value}: {$table}.campus_id sin la dimensión campus";
        }
    }

    expect($problems)->toBe([]);
})->with($enums);

it('AZ-S17: ningún permiso del módulo sobre un recurso con modality_id omite la dimensión modalidad', function (string $enum) {
    $problems = [];

    foreach ($enum::cases() as $permission) {
        $table = dimensionTableFor($permission);

        if ($permission->isPersonal() || $table === null || ! Schema::hasTable($table)) {
            continue;
        }

        if (Schema::hasColumn($table, 'modality_id') && ! in_array(Dimension::Modality, $permission->dimensions(), true) && ! isset(modalityDimensionExceptions()[$permission->value])) {
            $problems[] = "{$permission->value}: {$table}.modality_id sin la dimensión modalidad";
        }
    }

    expect($problems)->toBe([]);
})->with($enums);

it('AZ-S17: cada excepción de modalidad es solo del admin (D5) o solo de puestos de todo el Tec (D6), y sigue siendo necesaria', function (string $key, string $reason) {
    $registry = app(PermissionRegistry::class);
    $permission = collect($registry->permissions())->firstWhere('value', $key);

    expect($permission)->not->toBeNull()
        ->and(Schema::hasColumn(dimensionTableFor($permission), 'modality_id'))->toBeTrue()
        ->and($permission->dimensions())->not->toContain(Dimension::Modality);

    foreach ($registry->rolesGranting($permission) as $role) {
        expect(str_starts_with($reason, 'D6') && in_array($role, dimensionWholeTecRoles(), true))->toBeTrue("{$role->value} tiene {$key}");
    }
})->with(fn (): array => collect(modalityDimensionExceptions())->map(fn (string $reason, string $key): array => [$key, $reason])->all());

it('cada excepción es solo del admin (D5), solo de puestos de todo el Tec (D6) o de revisiones sin campus (RV)', function (string $key, string $reason) {
    $registry = app(PermissionRegistry::class);
    $permission = collect($registry->permissions())->firstWhere('value', $key);

    expect($permission)->not->toBeNull();

    if (str_starts_with($reason, 'D5')) {
        expect($registry->rolesGranting($permission))->toBe([], "{$key} es solo del admin");

        return;
    }

    if (str_starts_with($reason, 'RV')) {
        $check = DB::selectOne("select pg_get_constraintdef(oid) as definition from pg_constraint where conname = 'catalog_reviews_campus_check'");

        expect($check?->definition)->toContain('campus_id IS NULL')
            ->and($permission->dimensions())->not->toContain(Dimension::Campus)->not->toContain(Dimension::Modality)
            ->and(array_values(array_filter($registry->rolesGranting($permission), fn (Role $role): bool => in_array($role, [Role::JefeProyectoDocente, Role::Coordinador], true))))->toBe([], "{$key} no se concede a un puesto que lleva campus");

        return;
    }

    foreach ($registry->rolesGranting($permission) as $role) {
        expect(in_array($role, dimensionWholeTecRoles(), true))->toBeTrue("{$role->value} tiene {$key}, una excepción de todo el Tec");
    }
})->with(fn (): array => collect(dimensionExceptions())->map(fn (string $reason, string $key): array => [$key, $reason])->all());

it('AZ-S17: cada permiso acotado por la modalidad sigue siéndolo: su tabla tiene campus, no declara el campus y no escribe algo con campus', function (string $key) {
    $permission = collect(app(PermissionRegistry::class)->permissions())->firstWhere('value', $key);

    expect($permission)->not->toBeNull()
        ->and(Schema::hasColumn(dimensionTableFor($permission), 'campus_id'))->toBeTrue()
        ->and(dimensionHasCampus($permission))->toBeFalse()
        ->and($permission->dimensions())->toContain(Dimension::Modality)
        ->and(in_array($permission, CampusBoundWrites::all(), true))->toBeFalse();
})->with(array_keys(modalityLevelPermissions()));

it('cada excepción sigue siendo necesaria', function (string $key) {
    $permission = collect(app(PermissionRegistry::class)->permissions())->firstWhere('value', $key);

    expect(Schema::hasColumn(dimensionTableFor($permission), 'campus_id'))->toBeTrue()
        ->and(dimensionHasCampus($permission))->toBeFalse();
})->with(array_keys(dimensionExceptions()));

it('todo permiso concedido declara una dimensión que el puesto lleva en su nombramiento', function () {
    // CV25: `view_all` es de Recursos Humanos, que ve a los docentes de todo el Tec; la jefatura lo tiene concedido, pero solo
    // lo aporta la de Recursos Humanos (FacultyPermission::appliesTo()), y el personal, solo el de esa unidad.
    expect(array_values(array_diff(dimensionUncoveredGrants(app(PermissionRegistry::class)), [
        'jefe_departamento → faculty.teacher.view_all',
        'personal → faculty.teacher.view_all',
    ])))->toBe([]);
});

it('la guardia de dimensiones detecta una concesión que dejaría una dimensión vacía', function () {
    $registry = PermissionRegistry::fromDeclarations(
        [CorePermission::class],
        [Role::Coordinador->value => [CorePermission::OrgUnitView], Role::Subdireccion->value => [CorePermission::OrgUnitView]],
        [],
    );

    expect(dimensionUncoveredGrants($registry))->toBe(['coordinador → core.org_unit.view']);
});

it('la guardia de dimensiones es solo de permisos de gestión: uno personal concedido al docente no se señala', function () {
    $personal = PermissionRegistry::fromDeclarations([FakePermission::class], [Role::Docente->value => [FakePermission::ViewOwn]], []);
    $management = PermissionRegistry::fromDeclarations([FakePermission::class], [Role::Docente->value => [FakePermission::ViewAny]], []);

    expect(dimensionUncoveredGrants($personal))->toBe([])
        ->and(dimensionUncoveredGrants($management))->toBe(['docente → fake.thing.view_any']);
});
