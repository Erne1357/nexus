<?php

namespace App\Modules\Facilities\Events;

use App\Modules\Facilities\Models\MapElement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Se dio de alta un elemento en el borrador del mapa (CreateMapElement). Sale después del commit, así que nadie se entera de un cambio que se revirtió.
 */
final class MapElementCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public MapElement $element) {}
}
