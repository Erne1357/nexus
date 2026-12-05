<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Facilities\Queries\CampusMapPublicationQuery;
use App\Modules\Scheduling\Queries\CampusMapQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Inicio: el mapa del campus (tarea 1.24.1, ADR-0030), para todo el que tiene sesión (D6 del usuario, 20 de noviembre de
 * 2026), dentro de la app con la banda y el menú (D5). El mapa (resources/js/ubicatec) maneja su propio DOM y Livewire no
 * lo vuelve a pintar; sus datos reales (CampusMapQuery: lugares, departamentos y las clases del periodo de consulta de la credencial, TP-04, por omisión el en curso) van
 * embebidos como JSON, sin API. `?lugar=b:<edificio>` abre un lugar al cargar. La geometría es la publicación vigente del
 * mapa (CampusMapPublicationQuery): la página solo lleva su dirección (`mapUrl`), fuera de la caché de CampusMapQuery.
 *
 * Bandera `config('nexus.campus_map_3d')` (env CAMPUS_MAP_3D, por omisión true): con false vive un marcador estático con el
 * título y el periodo, sin assets de ubicatec ni visor (phpunit.xml la apaga para no pagar WebGL en las pruebas). El mismo
 * marcador sale si no hay publicación del mapa (`mapUrl` nulo).
 */
new #[Layout('layouts::app', ['fullBleed' => true])] #[Title('Inicio')] class extends Component
{
    #[Url]
    public ?string $lugar = null;

    /**
     * @return array{map: array<string, mixed>, mapUrl: ?string}
     */
    public function with(CampusMapQuery $query, CampusMapPublicationQuery $publications, Actor $context): array
    {
        // El campus del mapa se resuelve una sola vez por render: lo usan el mapa y la dirección de la publicación.
        $campusId = $query->mapCampusId();

        return ['map' => $query->forActor($context, $campusId), 'mapUrl' => $publications->url($campusId)];
    }
};
