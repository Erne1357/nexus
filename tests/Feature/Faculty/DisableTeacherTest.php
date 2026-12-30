<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\DisableTeacher;
use App\Modules\Faculty\Actions\SetTeacherActive;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| «Inhabilitar» y «Fallecido» (CV19, tarea 1.95, confirmado el 2 de diciembre de 2026): el docente queda inactivo en todo
| el Tec con su cuenta inhabilitada, aunque esté en otro departamento, y conserva sus adscripciones. El jefe de
| departamento puede, sin Recursos Humanos; el jefe de proyecto docente no (supuesto por confirmar). Valen CV-S8 y no
| sobre sí mismo.
*/

beforeEach(function () {
    $this->sc = Department::factory()->create(['code' => 'SC']);
    $this->ii = Department::factory()->create(['code' => 'II']);
});

it('CV19: DisableTeacher deja al docente inactivo, con su cuenta inhabilitada, sus adscripciones y el motivo', function (TeacherDeactivationReason $reason) {
    $user = User::factory()->create();
    $teacher = Teacher::factory()->adscribedTo($this->sc)->adscribedTo($this->ii, primary: false)->create(['user_id' => $user->id]);

    app(DisableTeacher::class)->handle($teacher, $reason, User::factory()->admin()->create(), ['department_id' => $this->sc->id]);

    $fresh = $teacher->fresh();
    $entry = Activity::query()->where('event', 'disabled')->sole();

    expect($fresh->is_active)->toBeFalse()
        ->and($fresh->deactivation_reason)->toBe($reason)
        ->and($fresh->adscriptions()->count())->toBe(2)
        ->and($user->fresh()->is_active)->toBeFalse()
        ->and($entry->properties['reason'])->toBe($reason->value)
        ->and($entry->properties['department_id'])->toBe($this->sc->id);
})->with([TeacherDeactivationReason::Deceased, TeacherDeactivationReason::Unknown]);

it('CV19: a un docente ya inactivo no se le inhabilita otra vez', function () {
    $teacher = Teacher::factory()->adscribedTo($this->sc)->inactive()->create();

    expect(fn () => app(DisableTeacher::class)->handle($teacher, TeacherDeactivationReason::Unknown))->toThrow(ValidationException::class);
});

it('CV19: reactivarlo borra el motivo, y una baja por otro camino lo deja nulo', function () {
    $teacher = Teacher::factory()->adscribedTo($this->sc)->create();
    app(DisableTeacher::class)->handle($teacher, TeacherDeactivationReason::Deceased);

    app(SetTeacherActive::class)->handle($teacher, true);
    expect($teacher->fresh()->deactivation_reason)->toBeNull()->and($teacher->fresh()->is_active)->toBeTrue();

    app(SetTeacherActive::class)->handle($teacher, false);
    expect($teacher->fresh()->deactivation_reason)->toBeNull()->and($teacher->fresh()->statusLabel())->toBe('Inactivo');
});

it('CV19: la palabra del estado es «Fallecido», «Inhabilitado», «Inactivo» o «Activo»', function () {
    expect(Teacher::factory()->make(['is_active' => true])->statusLabel())->toBe('Activo')
        ->and(Teacher::factory()->make(['is_active' => false, 'deactivation_reason' => 'deceased'])->statusLabel())->toBe('Fallecido')
        ->and(Teacher::factory()->make(['is_active' => false, 'deactivation_reason' => 'unknown'])->statusLabel())->toBe('Inhabilitado')
        ->and(Teacher::factory()->make(['is_active' => false])->statusLabel())->toBe('Inactivo');
});

describe('TeacherPolicy::disable (CV19, CV-S8)', function () {
    it('CV25: Recursos Humanos, la Subdirección y el admin pueden; la jefatura del departamento y la de proyecto docente no', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sc)->create();
        $jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
        $otherJefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->ii->id])->create();
        $jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['department_id' => $this->sc->id, 'campus_id' => Campus::factory()->create()->id])->create();
        $subdireccion = User::factory()->withRole(Role::Subdireccion, [])->create();
        $admin = User::factory()->admin()->create();

        expect(humanResourcesUser()->can('disable', $teacher))->toBeTrue()
            ->and($jefe->can('disable', $teacher))->toBeFalse()
            ->and($subdireccion->can('disable', $teacher))->toBeTrue()
            ->and($admin->can('disable', $teacher))->toBeTrue()
            ->and($jpd->can('disable', $teacher))->toBeFalse()
            ->and($otherJefe->can('disable', $teacher))->toBeFalse();
    });

    it('CV19, CV25: un docente en dos departamentos lo inhabilita Recursos Humanos, no sus jefaturas', function () {
        $teacher = Teacher::factory()->adscribedTo($this->ii)->adscribedTo($this->sc, primary: false)->create();

        expect(humanResourcesUser(Role::JefeDepartamento)->can('disable', $teacher))->toBeTrue()
            ->and(User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create()->can('disable', $teacher))->toBeFalse();
    });

    it('CV-S8: a quien ocupa un puesto solo lo inhabilitan el admin o la Subdirección, y nadie a sí mismo', function () {
        $jefe = humanResourcesUser();
        $holder = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->ii->id])->create();
        $onHolder = Teacher::factory()->adscribedTo($this->sc)->create(['user_id' => $holder->id]);
        $self = Teacher::factory()->adscribedTo($this->sc)->create(['user_id' => $jefe->id]);

        expect($jefe->can('disable', $onHolder))->toBeFalse()
            ->and(User::factory()->withRole(Role::Subdireccion, [])->create()->can('disable', $onHolder))->toBeTrue()
            ->and($jefe->can('disable', $self))->toBeFalse();
    });

    it('CV14: un docente inactivo no se inhabilita', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sc)->inactive()->create();

        expect(User::factory()->admin()->create()->can('disable', $teacher))->toBeFalse();
    });
});

it('CV19: la ficha dice «Fallecido» o «Inhabilitado» en la insignia del estado, e «Inactivo» si no hubo motivo', function () {
    $admin = User::factory()->admin()->create();
    $deceased = Teacher::factory()->adscribedTo($this->sc)->create();
    $unknown = Teacher::factory()->adscribedTo($this->sc)->create();
    $plain = Teacher::factory()->adscribedTo($this->sc)->inactive()->create();
    app(DisableTeacher::class)->handle($deceased, TeacherDeactivationReason::Deceased, $admin);
    app(DisableTeacher::class)->handle($unknown, TeacherDeactivationReason::Unknown, $admin);

    Livewire::actingAs($admin)->test('faculty::pages.teacher', ['teacher' => $deceased->id])->assertSee('Fallecido');
    Livewire::actingAs($admin)->test('faculty::pages.teacher', ['teacher' => $unknown->id])->assertSee('Inhabilitado')->assertDontSee('Fallecido');
    Livewire::actingAs($admin)->test('faculty::pages.teacher', ['teacher' => $plain->id])->assertSee('Inactivo')->assertDontSee('Inhabilitado');
});
