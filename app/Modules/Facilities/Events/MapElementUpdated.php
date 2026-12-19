<?php

namespace App\Modules\Facilities\Events;

use App\Modules\Facilities\Models\MapElement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Cambió un elemento del borrador del mapa (UpdateMapElement), también al ocultarlo o mostrarlo: `$changed` son los campos que cambiaron. Sale después del commit.
 */
final class MapElementUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<string>  $changed
     */
    public function __construct(public MapElement $element, public array $changed) {}
}
