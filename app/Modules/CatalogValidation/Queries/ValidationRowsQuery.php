<?php

namespace App\Modules\CatalogValidation\Queries;

use App\Modules\CatalogValidation\Enums\CatalogValidationPermission;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Models\Term;

/**
 * Por cada revisión que el puesto activo valida en el periodo de carga: los catálogos abiertos y los que faltan (MN-12). El
 * pendiente y el medidor de «Mi puesto» la piden los dos: se calcula una vez por usuario, perfil y periodo en la petición.
 * `scoped` (Octane); el proveedor la olvida al terminar cada petición.
 */
final class ValidationRowsQuery
{
    /** @var array<string, list<array{total: int, pending: int}>> */
    private array $memo = [];

    public function forget(): void
    {
        $this->memo = [];
    }

    /**
     * @return list<array{total: int, pending: int}>
     */
    public function for(Actor $context): array
    {
        $term = $context->loadTerm();

        if ($term === null || ! $context->allowsAny(CatalogValidationPermission::ReviewValidate)) {
            return [];
        }

        $key = implode('|', [$context->user()?->getKey(), $context->activeRole()?->value, $term->getKey()]);

        return $this->memo[$key] ??= $this->compute($context, $term);
    }

    /**
     * @return list<array{total: int, pending: int}>
     */
    private function compute(Actor $context, Term $term): array
    {
        $reviews = app(CatalogReviewQuery::class);
        $opened = $reviews->openedCatalogs($term);
        $active = $reviews->activeOwners()->pluck('id')->all();

        return $reviews->ownersFor($context)
            ->filter(fn (ReviewOwner $owner): bool => in_array($owner->id, $active, true)
                && CatalogReviewQuery::allowsOn($context, CatalogValidationPermission::ReviewValidate, $owner->id))
            ->map(fn (ReviewOwner $owner): array => [
                'total' => count(array_filter($owner->catalogs(), fn ($catalog): bool => in_array($catalog, $opened, true))),
                'pending' => count($reviews->pendingOf($term, $owner)),
            ])
            ->values()
            ->all();
    }
}
