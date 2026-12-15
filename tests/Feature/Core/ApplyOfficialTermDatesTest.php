<?php

use App\Modules\Core\Models\Term;
use Spatie\Activitylog\Models\Activity;

/*
| TP-01: core:apply-official-term-dates corrige los periodos que ya existían con las fechas del calendario oficial.
*/

it('TP-01: --dry-run informa y no escribe', function () {
    $term = Term::factory()->create(['code' => '20263', 'starts_on' => '2026-08-17', 'ends_on' => '2026-12-11']);

    $this->artisan('core:apply-official-term-dates --dry-run')
        ->expectsOutputToContain('20263')
        ->assertSuccessful();

    expect($term->fresh()->starts_on->toDateString())->toBe('2026-08-17')
        ->and(Activity::query()->where('subject_id', $term->getKey())->where('description', 'like', 'Actualizó el periodo%')->count())->toBe(0);
});

it('TP-01: corrige 20263 a 24 ago–11 dic con bitácora y no toca otros periodos', function () {
    $term = Term::factory()->create(['code' => '20263', 'starts_on' => '2026-08-17', 'ends_on' => '2026-12-11']);
    $other = Term::factory()->create(['code' => '20253', 'starts_on' => '2025-08-17', 'ends_on' => '2025-12-11']);
    $already = Term::factory()->create(['code' => '20271', 'starts_on' => '2027-01-25', 'ends_on' => '2027-05-28']);

    $this->artisan('core:apply-official-term-dates')->assertSuccessful();

    expect($term->fresh()->starts_on->toDateString())->toBe('2026-08-24')
        ->and($term->fresh()->ends_on->toDateString())->toBe('2026-12-11')
        ->and($other->fresh()->starts_on->toDateString())->toBe('2025-08-17')
        ->and($already->fresh()->ends_on->toDateString())->toBe('2027-05-28')
        ->and(Activity::query()->where('subject_id', $term->getKey())->where('description', 'Actualizó el periodo 20263')->count())->toBe(1);
});
