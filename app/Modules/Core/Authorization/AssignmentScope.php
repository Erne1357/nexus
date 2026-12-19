<?php

namespace App\Modules\Core\Authorization;

use App\Modules\Core\Enums\Role;

/**
 * Un nombramiento vigente como dato plano, para el snapshot cacheado: el puesto y su alcance (nulo = sin límite en esa
 * dimensión). La modalidad (AZ-S17) va al final. `permissions` es el límite del nombramiento (CO-15,
 * `role_assignments.permission_limit`): nulo es todo lo que el puesto concede; una lista de claves, solo esas.
 */
final readonly class AssignmentScope
{
    /**
     * @param  list<string>|null  $permissions
     */
    public function __construct(
        public Role $role,
        public ?string $campusId,
        public ?string $unitId,
        public ?string $careerId,
        public ?string $modalityId,
        public ?array $permissions = null,
    ) {}

    /**
     * CO-15: si el límite del nombramiento deja la clave (sin límite, todas).
     */
    public function permits(string $permissionKey): bool
    {
        return $this->permissions === null || in_array($permissionKey, $this->permissions, true);
    }

    /**
     * El valor del nombramiento en la dimensión; null si no la fija.
     */
    public function value(Dimension $dimension): ?string
    {
        return match ($dimension) {
            Dimension::Campus => $this->campusId,
            Dimension::Unit => $this->unitId,
            Dimension::Career => $this->careerId,
            Dimension::Modality => $this->modalityId,
        };
    }

    /**
     * @return array{role: string, campus_id: ?string, org_unit_id: ?string, career_id: ?string, modality_id: ?string, permissions: ?list<string>}
     */
    public function toArray(): array
    {
        return [
            'role' => $this->role->value,
            'campus_id' => $this->campusId,
            'org_unit_id' => $this->unitId,
            'career_id' => $this->careerId,
            'modality_id' => $this->modalityId,
            'permissions' => $this->permissions,
        ];
    }

    /**
     * El nombramiento de un arreglo de toArray(), o null si no lo es: falta un campo, uno es de otro tipo o el puesto
     * ya no existe. Nunca completa un campo faltante, porque un alcance nulo es «sin límite» y ampliaría el acceso: uno
     * guardado antes de la modalidad (sin `modality_id`) o antes de las pestañas (sin `permissions`, CO-15) se descarta:
     * leído como nulo, el límite sería «todo lo del puesto».
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function tryFromArray(array $data): ?self
    {
        $role = is_string($data['role'] ?? null) ? Role::tryFrom($data['role']) : null;

        if ($role === null) {
            return null;
        }

        foreach (['campus_id', 'org_unit_id', 'career_id', 'modality_id'] as $field) {
            if (! array_key_exists($field, $data) || ! ($data[$field] === null || is_string($data[$field]))) {
                return null;
            }
        }

        $permissions = $data['permissions'] ?? null;

        if (! array_key_exists('permissions', $data) || ! ($permissions === null || (is_array($permissions) && array_is_list($permissions) && array_all($permissions, fn (mixed $key): bool => is_string($key))))) {
            return null;
        }

        return new self($role, $data['campus_id'], $data['org_unit_id'], $data['career_id'], $data['modality_id'], $permissions);
    }
}
