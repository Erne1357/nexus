<?php

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectAlias;
use App\Modules\Academic\Queries\SubjectAliasQuery;

function spcAlias(Subject $subject, string $code, ?StudyPlan $plan = null): void
{
    SubjectAlias::query()->create(['subject_id' => $subject->id, 'study_plan_id' => $plan?->id, 'code' => $code]);
}

it('meta 8: en un plan, su alias del SII; sin él, el menor alias de la materia; sin ninguno, su clave', function () {
    $isic = StudyPlan::factory()->create();
    $other = StudyPlan::factory()->create();
    $calc = Subject::factory()->create(['code' => 'ACF-0901']);
    $bare = Subject::factory()->create(['code' => 'XYZ-1001']);
    $lonely = Subject::factory()->create(['code' => 'LON-2002']);
    $same = Subject::factory()->create(['code' => 'SAM-3003']);
    spcAlias($calc, '1EA', $isic);
    spcAlias($calc, '0AA', $other);
    spcAlias($lonely, 'ZZ2', $other);
    spcAlias($lonely, 'ZZ1');
    spcAlias($same, 'SAM-3003', $isic);

    $codes = app(SubjectAliasQuery::class)->primaryCodes([$calc->id, $bare->id, $lonely->id, $same->id], $isic->id);

    expect($codes[$calc->id])->toBe(['primary' => '1EA', 'secondary' => 'ACF-0901'])
        ->and($codes[$bare->id])->toBe(['primary' => 'XYZ-1001', 'secondary' => null])
        ->and($codes[$lonely->id])->toBe(['primary' => 'ZZ1', 'secondary' => 'LON-2002'])
        ->and($codes[$same->id])->toBe(['primary' => 'SAM-3003', 'secondary' => null]);

    expect(app(SubjectAliasQuery::class)->primaryCodes([$calc->id]))->toBe([$calc->id => ['primary' => '0AA', 'secondary' => 'ACF-0901']])
        ->and(app(SubjectAliasQuery::class)->primaryCodes([]))->toBe([]);
});
