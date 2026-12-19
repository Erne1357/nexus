<?php

namespace App\Modules\Facilities\Events;

use App\Modules\Facilities\Models\MapPublication;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Se publicó el mapa de un campus (PublishCampusMap): `$publication` es la nueva publicación viva (MP-05). Sale después del commit.
 */
final class CampusMapPublished implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public MapPublication $publication) {}
}
