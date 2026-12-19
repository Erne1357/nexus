<?php

use App\Modules\Core\Authorization\PermissionRegistry;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\ModuleServiceProvider;
use Tests\Fixtures\Authorization\FakePermission;

/*
| RuleSettingPolicy (RC-04, L2): el admin ve y cambia los choques y lee los lineamientos; los tres permisos no son candado.
*/

if (! function_exists('grantRuleConfig')) {
    /**
     * Cambia el registro de permisos por el real más una concesión extra a un puesto.
     *
     * @param  list<CorePermission>  $permissions
     */
    function grantRuleConfig(Role $role, array $permissions): void
    {
        $extra = new class(app()) extends ModuleServiceProvider
        {
            /** @var array<string, list<CorePermission>> */
            public array $extra = [];

            public function permissions(): array
            {
                return [FakePermission::class];
            }

            public function grants(): array
            {
                return $this->extra;
            }
        };
        $extra->extra = [$role->value => $permissions];

        app()->instance(PermissionRegistry::class, PermissionRegistry::fromModules([...app()->getProviders(ModuleServiceProvider::class), $extra]));
        app()->forgetScopedInstances();
    }
}

it('RC-04: solo el admin ve y cambia los choques de fábrica', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('viewAny', RuleSetting::class))->toBeTrue()
        ->and($admin->can('update', RuleSetting::class))->toBeTrue();
});

it('RC-04: de fábrica ningún otro puesto ve ni cambia los choques', function (Role $role, array $scope) {
    $user = User::factory()->withRole($role, ['campus_id' => Campus::factory()->create()->id, ...$scope])->create();

    expect($user->can('viewAny', RuleSetting::class))->toBeFalse()
        ->and($user->can('update', RuleSetting::class))->toBeFalse()
        ->and($user->can('viewGuidelines', RuleSetting::class))->toBeFalse();
})->with([
    'coordinador' => [Role::Coordinador, fn () => ['career_id' => careerKey(20)]],
    'jefe de departamento' => [Role::JefeDepartamento, fn () => ['department_id' => departmentKey(10)]],
    'subdirección' => [Role::Subdireccion, []],
    'docente' => [Role::Docente, []],
]);

it('L2: solo el admin lee los lineamientos de fábrica', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('viewGuidelines', RuleSetting::class))->toBeTrue();
});

it('RC-04: los tres permisos no son candado y se pueden dar a otro puesto', function () {
    grantRuleConfig(Role::Subdireccion, [CorePermission::RuleView, CorePermission::RuleUpdate, CorePermission::GuidelineView]);
    $user = User::factory()->withRole(Role::Subdireccion, ['campus_id' => Campus::factory()->create()->id])->create();

    expect($user->can('viewAny', RuleSetting::class))->toBeTrue()
        ->and($user->can('update', RuleSetting::class))->toBeTrue()
        ->and($user->can('viewGuidelines', RuleSetting::class))->toBeTrue();
});

it('niega todo a quien no tiene nombramiento ni a un admin desactivado', function () {
    $inactive = User::factory()->admin()->create(['is_active' => false]);
    $plain = User::factory()->create();

    expect($inactive->can('viewAny', RuleSetting::class))->toBeFalse()
        ->and($plain->can('viewAny', RuleSetting::class))->toBeFalse()
        ->and($plain->can('update', RuleSetting::class))->toBeFalse();
});
