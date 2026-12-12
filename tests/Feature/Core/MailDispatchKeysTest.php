<?php

use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Notifications\AccessInvitation;
use App\Modules\Core\Notifications\MailAccountTest;
use App\Modules\Core\Notifications\PasswordResetLink;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Notifications\UserEmailChanged;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;

/*
| Cada aviso lleva la llave de su envío (1.159) y su correo la marca en la cabecera `nexus_dispatch`.
*/

function invitation(string ...$dispatch): AccessInvitation
{
    return new AccessInvitation('ABCD800101XX1', 'Ana', 'https://nexus.test/access/x', CarbonImmutable::now()->addDays(7), null, ...$dispatch);
}

it('la invitación al publicar lleva staffing.selection_invitation y la del botón core.access_invitation', function () {
    expect(invitation()->mailDispatch())->toBe('core.access_invitation')
        ->and(invitation()->sentByHand())->toBeTrue()
        ->and(invitation('staffing.selection_invitation')->mailDispatch())->toBe('staffing.selection_invitation')
        ->and(invitation('staffing.selection_invitation')->sentByHand())->toBeFalse()
        ->and(invitation('catalog_validation.teacher_invitation')->sentByHand())->toBeFalse()
        ->and(invitation('faculty.invitation_on_email_change')->sentByHand())->toBeFalse();
});

it('una AccessInvitation serializada sin llave cae en core.access_invitation', function () {
    $payload = serialize(invitation('staffing.selection_invitation'));
    $old = preg_replace('/s:\d+:"\0'.preg_quote(AccessInvitation::class, '/').'\0dispatch";s:\d+:"[^"]*";/', '', $payload, -1, $removed);
    $old = preg_replace_callback('/^(O:\d+:"[^"]+":)(\d+)/', fn (array $m): string => $m[1].($m[2] - 1), $old);

    expect($removed)->toBe(1);

    $restored = unserialize($old);

    expect($restored->mailDispatch())->toBe('core.access_invitation')
        ->and($restored->sentByHand())->toBeTrue();
});

it('el aviso de turno por cambio lleva staffing.selection_turn_changed', function () {
    $at = CarbonImmutable::now();

    expect((new SelectionTurnPublished('t', 'm', 'Sistemas', $at, $at->addMinutes(30)))->mailDispatch())->toBe('staffing.selection_turn_published')
        ->and((new SelectionTurnPublished('t', 'm', 'Sistemas', $at, $at->addMinutes(30), SelectionTurnPublished::CHANGED))->mailDispatch())->toBe('staffing.selection_turn_changed');
});

it('el restablecimiento lleva la llave de quien lo pide', function () {
    expect((new PasswordResetLink('u', 'Ana', 'https://nexus.test/r', 60))->mailDispatch())->toBe('core.password_reset_self')
        ->and((new PasswordResetLink('u', 'Ana', 'https://nexus.test/r', 60, PasswordResetLink::ADMIN))->mailDispatch())->toBe('core.password_reset_admin');
});

it('el correo lleva el encabezado nexus_dispatch', function () {
    $notifiable = new AnonymousNotifiable;
    $cases = [
        ['faculty.invitation_on_email_change', invitation('faculty.invitation_on_email_change')],
        ['core.password_reset_self', new PasswordResetLink('u', 'Ana', 'https://nexus.test/r', 60)],
        ['core.temporary_credentials', new TemporaryCredentials('u', 'Ana', 'pass')],
        ['core.mail_test', new MailAccountTest('ADMIN', 'nexus@cdjuarez.tecnm.mx')],
        ['core.email_changed', new UserEmailChanged('u', 'Ana', 'Admin', CarbonImmutable::now(), null)],
        ['staffing.selection_turn_changed', new SelectionTurnPublished('t', 'm', 'Sistemas', CarbonImmutable::now(), CarbonImmutable::now()->addMinutes(30), SelectionTurnPublished::CHANGED)],
    ];

    foreach ($cases as [$key, $notification]) {
        $metadata = $notification->toMail($notifiable)->metadata;

        expect($metadata)->toHaveKey(MailDispatches::HEADER)
            ->and($metadata[MailDispatches::HEADER])->toBe($key);
    }
});

it('el registro de los módulos reales tiene exactamente los 24 envíos de la spec', function () {
    $keys = array_map(fn ($dispatch) => $dispatch->key, app(MailDispatchRegistry::class)->all());
    sort($keys);

    $expected = [
        'academic_load.republished', 'catalog_validation.opened', 'catalog_validation.reminder', 'catalog_validation.teacher_invitation',
        'core.access_invitation', 'core.email_changed', 'core.mail_test', 'core.password_reset_admin', 'core.password_reset_self', 'core.temporary_credentials',
        'faculty.invitation_on_email_change', 'staffing.change_alternative_moves_group', 'staffing.change_moved_teacher_groups',
        'staffing.selection_access_held', 'staffing.selection_cancelled', 'staffing.selection_extra_round', 'staffing.selection_finished_pending',
        'staffing.selection_invitation', 'staffing.selection_prior_choice_hours', 'staffing.selection_turn_changed', 'staffing.selection_turn_published',
        'staffing.selection_turn_starting', 'staffing.teacher_assignment_changed', 'students.credential_request',
    ];

    expect($keys)->toBe($expected)->toHaveCount(24);
});
