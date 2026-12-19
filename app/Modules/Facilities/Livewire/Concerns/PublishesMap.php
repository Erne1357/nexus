<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Actions\ActivateMapPublication;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Publicar el borrador y volver a una versión anterior en el editor del mapa (`facilities::pages.map-editor`; MP-05,
 * MP-06, MP-12), con su estado, sus acciones y lo que pinta: el modal de «Publicar», el cajón de «Versiones» y la
 * pregunta de «Volver a esta versión» (Views/map-editor). Las dos cambian el Inicio de todos, así que piden `publish` de
 * MapElementPolicy sobre el campus del mapa y preguntan antes en un `x-modal`: volver a una versión guarda cuál en
 * `activatingId` (`askActivation`) y solo `activatePublication` la activa.
 *
 * Usa de la página `checkDraft()`, la cuenta de faltas (`violationIds`, `violationCount`, `missingTerrain`) y `success()`.
 */
trait PublishesMap
{
    public bool $showPublish = false;

    public bool $showVersions = false;

    public bool $showActivation = false;

    /** La versión a la que se pidió volver y espera la confirmación; el navegador no la puede cambiar. */
    #[Locked]
    public ?string $activatingId = null;

    /** Su fecha y hora, para la pregunta. */
    #[Locked]
    public ?string $activatingAt = null;

    /** Las faltas con que `publishMap` se negó, un mensaje por cada una (MP-12). */
    #[Locked]
    public array $publishErrors = [];

    /** Lo que pasó al volver a una versión, si no se pudo. */
    #[Locked]
    public ?string $versionsNotice = null;

    public function updatedPublishesMap(string $property): void
    {
        if ($property === 'showPublish') {
            $this->publishErrors = [];
        }

        if ($property === 'showVersions') {
            $this->versionsNotice = null;
        }

        // Cerrar la pregunta la olvida: una versión solo se activa con su pregunta a la vista.
        if ($property === 'showActivation' && ! $this->showActivation) {
            $this->reset('activatingId', 'activatingAt');
        }
    }

    /**
     * Publica el borrador (MP-05). Si rompe una regla (MP-12) no publica: deja el modal abierto con las faltas. Con un
     * formulario abierto no lo toca.
     */
    public function publishMap(MapElementQuery $elements, PublishCampusMap $publish): void
    {
        $campus = $this->publishingCampus($elements);

        try {
            $publish->handle($campus);
        } catch (ValidationException $e) {
            $this->publishErrors = array_values($e->errors()['map'] ?? []);
            $this->showPublish = true;
            $this->checkDraft($elements);

            return;
        }

        $this->publishErrors = [];
        $this->showPublish = false;
        $this->violationIds = [];
        $this->violationCount = 0;
        $this->missingTerrain = false;
        $this->success('Mapa publicado', 'El Inicio ya muestra esta versión.');
    }

    /**
     * Pregunta antes de volver a una versión del campus del mapa: guarda cuál y abre el modal. Una que ya se borró (se
     * guardan 20) o de otro campus es un aviso.
     */
    public function askActivation(string $id, MapElementQuery $elements): void
    {
        $campus = $this->publishingCampus($elements);
        $publication = $elements->findPublication($campus->id, $id, ['id', 'created_at']);

        if ($publication === null) {
            $this->versionsNotice = 'Esa versión ya no está guardada.';

            return;
        }

        $this->activatingId = $publication->id;
        $this->activatingAt = $publication->created_at->timezone(config('app.timezone'))->translatedFormat('j M Y, H:i');
        $this->showActivation = true;
    }

    /**
     * Vuelve viva la versión que se preguntó (`activatingId`); sin pregunta no hace nada. Si se borró entre la pregunta
     * y la confirmación, es un aviso.
     */
    public function activatePublication(MapElementQuery $elements, ActivateMapPublication $activate): void
    {
        $campus = $this->publishingCampus($elements);
        $id = $this->activatingId;
        $this->reset('activatingId', 'activatingAt', 'showActivation');

        if ($id === null) {
            return;
        }

        try {
            $activate->handle($elements->findPublication($campus->id, $id) ?? throw new ModelNotFoundException);
        } catch (ModelNotFoundException) {
            $this->versionsNotice = 'Esa versión ya no está guardada.';

            return;
        }

        $this->versionsNotice = null;
        $this->showVersions = false;
        $this->success('Versión activada', 'El Inicio muestra de nuevo esa versión.');
    }

    /**
     * Lo que pintan el encabezado, el modal y el cajón: cuántos cambios lleva el borrador sin publicar; con el modal de
     * «Publicar» abierto, si el punto de partida del mapa quedaría en el origen (un aviso, no impide publicar); y, con el
     * cajón abierto, las versiones guardadas.
     *
     * @return array<string, mixed>
     */
    private function publishingData(?Campus $campus, MapElementQuery $elements): array
    {
        return [
            'unpublished' => $campus === null ? 0 : $elements->unpublishedCount($campus->id),
            'startAtOrigin' => $campus !== null && $this->showPublish && $elements->startsAtOrigin($campus->id),
            'publications' => $campus === null || ! $this->showVersions ? collect() : $elements->publications($campus->id),
        ];
    }

    /**
     * El campus del mapa, para quien puede publicarlo (MP-06); sin mapa en la base es 404.
     */
    private function publishingCampus(MapElementQuery $elements): Campus
    {
        $campus = $elements->mapCampus() ?? abort(404);
        $this->authorize('publish', [MapElement::class, $campus]);

        return $campus;
    }
}
