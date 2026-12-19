<?php

namespace App\Modules\Facilities\Support;

use App\Modules\Core\Exceptions\InvalidPhoto;
use App\Modules\Core\Exceptions\PhotoNotSaved;
use App\Modules\Core\Support\PhotoNormalizer;
use App\Modules\Facilities\Models\MapElement;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * La foto de un elemento del mapa: el disco `map_photos` guarda `<id del elemento>/<AAAAMMDDHHMMSS>.jpg`, achicada a
 * 1280 px de ancho. El nombre sale solo del id y del reloj, nunca del archivo subido. No cambia el elemento (quien llama
 * guarda la ruta en `attributes.photo`) y una foto nueva no borra la anterior: la dirección de cada versión no cambia.
 */
final class MapPhotos
{
    public function __construct(private readonly PhotoNormalizer $normalizer) {}

    /**
     * @return string la ruta web, `/mapa/foto/<id>/<AAAAMMDDHHMMSS>`
     *
     * @throws InvalidPhoto
     * @throws PhotoNotSaved si el disco no deja escribir
     */
    public function store(MapElement $element, string $sourcePath): string
    {
        $bytes = $this->normalizer->landscape($sourcePath);
        $version = now()->format('YmdHis');

        try {
            $saved = $this->disk()->put("{$element->id}/{$version}.jpg", $bytes);
        } catch (FilesystemException $e) {
            throw new PhotoNotSaved($e->getMessage(), $e);
        }

        if (! $saved) {
            throw new PhotoNotSaved;
        }

        return "/mapa/foto/{$element->id}/{$version}";
    }

    /**
     * Borra la foto de una ruta web que `store` dio: para deshacer una foto cuyo elemento no se pudo guardar. Una ruta
     * que no tiene esa forma no borra nada.
     */
    public function delete(string $webPath): void
    {
        if (preg_match('#\A/mapa/foto/([0-9a-f-]{36})/(\d{14})\z#', $webPath, $matches) === 1) {
            $this->disk()->delete("{$matches[1]}/{$matches[2]}.jpg");
        }
    }

    /** La foto como respuesta en flujo con caché para siempre, o null si no existe. */
    public function response(MapElement $element, string $version): ?StreamedResponse
    {
        $path = "{$element->id}/{$version}.jpg";

        if (preg_match('/^\d{14}$/', $version) !== 1 || ! $this->disk()->exists($path)) {
            return null;
        }

        return $this->disk()->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('map_photos');
    }
}
