<?php

use App\Modules\Academic\Models\Department;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Position\PositionPanels;
use Illuminate\Support\Facades\DB;

/*
| MN-12: lo que CatalogValidation pone en «Mi puesto» del jefe que valida: sus catálogos por validar como pendiente
| principal hacia «Validar catálogos», y «Catálogos validados» como medidor. Otro puesto no ve ninguno.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271']);
    $this->sis = Department::factory()->create(['code' => 'SIS']);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sis->id])->create();
    app(CreateTermReviews::class)->handle($this->term, [Catalog::Teachers, Catalog::Rooms]);
});

function panelsFor(User $user, Role $role): array
{
    actingAsRole($user, $role);
    $actor = app(Actor::class);
    $panels = app(PositionPanels::class);

    return [$panels->pendingFor($actor), $panels->progressFor($actor)];
}

it('MN-12: el jefe ve sus registros por validar como pendiente principal hacia Validar catálogos', function () {
    [$pending] = panelsFor($this->jefe, Role::JefeDepartamento);

    expect($pending)->toHaveCount(1)
        ->and($pending[0]->count)->toBe(2)
        ->and($pending[0]->route)->toBe('catalog-validation.review')
        ->and($pending[0]->primary)->toBeTrue()
        ->and($pending[0]->label)->toContain('por validar');
});

it('MN-12: «Catálogos validados» cuenta lo validado de lo abierto', function () {
    CatalogReview::query()->where('department_id', $this->sis->id)->where('catalog', Catalog::Teachers)->update(['status' => ReviewStatus::Validated, 'validated_at' => now()]);

    [$pending, $progress] = panelsFor($this->jefe, Role::JefeDepartamento);

    expect($pending[0]->count)->toBe(1)
        ->and($progress)->toHaveCount(1)
        ->and($progress[0]->label)->toBe('Catálogos validados')
        ->and([$progress[0]->value, $progress[0]->total])->toBe([1, 2]);
});

it('MN-12: con todo validado no hay pendiente y el medidor queda completo', function () {
    CatalogReview::query()->update(['status' => ReviewStatus::Validated, 'validated_at' => now()]);

    [$pending, $progress] = panelsFor($this->jefe, Role::JefeDepartamento);

    expect($pending)->toBe([])
        ->and([$progress[0]->value, $progress[0]->total])->toBe([2, 2]);
});

it('MN-12: otro puesto no ve ese pendiente ni ese medidor', function (Role $role, array $scope) {
    [$pending, $progress] = panelsFor(User::factory()->withRole($role, $scope)->create(), $role);

    expect($pending)->toBe([])->and($progress)->toBe([]);
})->with([
    'Subdirección' => [Role::Subdireccion, []],
    'docente' => [Role::Docente, []],
]);

it('MN-12: el jefe no cuenta lo pendiente de otro departamento', function () {
    $otro = Department::factory()->create(['code' => 'ELE']);
    app(CreateTermReviews::class)->handle($this->term, [Catalog::Teachers, Catalog::Rooms]);
    CatalogReview::query()->where('department_id', $this->sis->id)->update(['status' => ReviewStatus::Validated, 'validated_at' => now()]);

    [$pending, $progress] = panelsFor($this->jefe, Role::JefeDepartamento);

    expect($pending)->toBe([])
        ->and([$progress[0]->value, $progress[0]->total])->toBe([2, 2])
        ->and($otro->exists)->toBeTrue();
});

it('MN-12: sin validación abierta no hay pendiente ni medidor', function () {
    CatalogReview::query()->delete();

    [$pending, $progress] = panelsFor($this->jefe, Role::JefeDepartamento);

    expect($pending)->toBe([])->and($progress)->toBe([]);
});

it('MN-12: el pendiente y el medidor comparten una sola lectura de las revisiones en la petición', function () {
    actingAsRole($this->jefe, Role::JefeDepartamento);
    $actor = app(Actor::class);
    $panels = app(PositionPanels::class);

    DB::enableQueryLog();
    $panels->pendingFor($actor);
    $afterPending = count(DB::getQueryLog());
    $panels->progressFor($actor);
    $afterBoth = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($afterBoth)->toBe($afterPending);
});
