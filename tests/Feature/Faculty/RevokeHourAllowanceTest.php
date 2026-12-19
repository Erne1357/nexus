<?php

use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\GrantHourAllowance;
use App\Modules\Faculty\Actions\RevokeHourAllowance;
use App\Modules\Faculty\Events\HourAllowanceChanged;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherHourAllowance;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

/*
| Quitar las horas autorizadas de un docente en un periodo (SEL-12; lo usa ResetSelectionToDraft al regresar una
| selección a borrador): borra la fila, deja bitácora con las horas y la razón y avisa que cambió el límite de HC-08.
| Nombres ficticios.
*/

it('borra la autorización, deja bitácora y avisa del cambio', function () {
    $teacher = Teacher::factory()->create(['name' => 'Docente Ficticio']);
    $term = Term::factory()->create();
    $actor = User::factory()->create();
    $allowance = app(GrantHourAllowance::class)->handle($teacher, $term, 24, 'Cerró su carga (SEL-05).', $actor);
    Event::fake([HourAllowanceChanged::class]);

    app(RevokeHourAllowance::class)->handle($allowance, 'Corrección de datos: la selección volvió a borrador.', $actor);

    expect(TeacherHourAllowance::query()->whereKey($allowance->id)->exists())->toBeFalse();

    $entry = Activity::query()->where('event', 'hour_allowance_revoked')->sole();
    expect($entry->causer_id)->toBe($actor->id)
        ->and($entry->subject_id)->toBe($teacher->id)
        ->and($entry->properties->all())->toMatchArray([
            'teacher_id' => $teacher->id,
            'term_id' => $term->id,
            'hours' => 24,
            'granted_reason' => 'Cerró su carga (SEL-05).',
            'reason' => 'Corrección de datos: la selección volvió a borrador.',
        ]);

    Event::assertDispatched(HourAllowanceChanged::class, fn (HourAllowanceChanged $event): bool => $event->allowance->teacher_id === $teacher->id && $event->allowance->term_id === $term->id);
});

it('una autorización que ya no existe no hace nada', function () {
    $teacher = Teacher::factory()->create();
    $actor = User::factory()->create();
    $allowance = app(GrantHourAllowance::class)->handle($teacher, Term::factory()->create(), 10, 'Elección previa (SEL-16).', $actor);
    TeacherHourAllowance::query()->whereKey($allowance->id)->delete();
    Event::fake([HourAllowanceChanged::class]);

    app(RevokeHourAllowance::class)->handle($allowance, 'Corrección', $actor);

    expect(Activity::query()->where('event', 'hour_allowance_revoked')->exists())->toBeFalse();
    Event::assertNotDispatched(HourAllowanceChanged::class);
});
