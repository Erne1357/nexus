<?php

namespace App\Modules\Facilities\Events;

use App\Modules\Facilities\Models\MapElement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Se eliminó un elemento del borrador del mapa (DeleteMapElement; MP-07): el principal, no las filas que se fueron con un estacionamiento. Sale después del commit.
 */
final class MapElementDeleted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public MapElement $element) {}
}
