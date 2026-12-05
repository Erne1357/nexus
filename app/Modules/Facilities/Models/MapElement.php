<?php

namespace App\Modules\Facilities\Models;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Database\Factories\MapElementFactory;
use App\Modules\Facilities\Enums\MapElementKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Elemento del borrador del mapa de un campus. `points` son pares [lat, lng].
 *
 * Cuidado: la columna `attributes` se lee desde fuera (`$element->attributes`), pero dentro de esta clase
 * `$this->attributes` es el arreglo interno de Eloquent con todas las columnas; no la uses esperando la columna.
 */
#[Fillable(['campus_id', 'kind', 'key', 'name', 'building_id', 'floor', 'room_id', 'parent_id', 'points', 'attributes', 'position', 'is_active'])]
#[UseFactory(MapElementFactory::class)]
class MapElement extends Model
{
    /** @use HasFactory<MapElementFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MapElementKind::class,
            'points' => 'array',
            'attributes' => 'array',
            'floor' => 'integer',
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Cómo se nombra el elemento en un mensaje o en la lista: la etiqueta de su tipo y su nombre o, sin nombre, su
     * llave («Oficina Cubículo 9»). El terreno es solo su etiqueta; un edificio lleva el nombre de su edificio del
     * catálogo si lo tiene (quien lista carga `building` antes); y si el texto ya empieza con la etiqueta, no se
     * repite («Edificio Rivera Lara», no «Edificio Edificio Rivera Lara»).
     *
     * @return Attribute<string, never>
     */
    protected function label(): Attribute
    {
        return Attribute::get(function (): string {
            $kind = $this->kind->label();

            if ($this->kind === MapElementKind::Terrain) {
                return $kind;
            }

            $name = ($this->kind === MapElementKind::Building ? $this->building?->name : null) ?? $this->name ?? $this->key;

            return mb_stripos($name, $kind) === 0 ? $name : "{$kind} {$name}";
        });
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<MapElement, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<MapElement, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
