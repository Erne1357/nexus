<?php

use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Validation\SessionCandidate;
use App\Modules\Staffing\Actions\ChangeRequests\AssessChangeImpact;

/*
| Las alternativas del motor se revisan con AssessChangeImpact::simulateSessions(), que obedece los estados (RC-01).
*/

it('RC-01: una alternativa con HC-04 en Apagado y la sesión fuera de la ventana de la modalidad (dentro de 7:00-22:00) ya no se descarta', function () {
    $group = Group::factory()->create(['code' => 'D']);
    GroupSession::factory()->for($group)->on(1, '10:00', '12:00')->create();
    $candidates = [$group->id => [new SessionCandidate(1, '21:00', '22:00')]];
    $simulate = fn (): array => array_column(app(AssessChangeImpact::class)->simulateSessions($group->term_id, $group->modality_id, $candidates)['hard'], 'rule');

    $blocks = $simulate();
    RuleSetting::factory()->create(['rule' => 'HC-04', 'state' => RuleState::Off]);
    app()->forgetInstance(RuleConfig::class);
    $off = $simulate();

    expect($blocks)->toContain('HC-04')
        ->and($off)->not->toContain('HC-04');
});
