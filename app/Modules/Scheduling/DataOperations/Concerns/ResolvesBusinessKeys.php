<?php

namespace App\Modules\Scheduling\DataOperations\Concerns;

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\Group;

/**
 * Para los tipos de operación de los paquetes de datos (ADR-0042) de Scheduling y de los módulos a su derecha: resuelve
 * las claves de negocio del archivo (código del periodo, clave de modalidad, código de departamento, RFC, clave de
 * materia y código de grupo, código de salón) a registros, o lanza InvalidDataPackage con lo que no existe. Nunca recibe
 * UUID.
 *
 * Un grupo es `{materia, codigo}` dentro del periodo: no cancelado y único por `groups_code_unique` (periodo, materia y
 * código). `campus` es opcional y solo confirma: si viene y no es el del grupo, falla.
 */
trait ResolvesBusinessKeys
{
    /**
     * Las reglas de un grupo en el campo `$field`.
     *
     * @return array<string, list<string>>
     */
    protected static function groupRules(string $field): array
    {
        return [
            $field => ['required', 'array:materia,codigo,campus'],
            "{$field}.materia" => ['required', 'string'],
            "{$field}.codigo" => ['required', 'string'],
            "{$field}.campus" => ['nullable', 'string'],
        ];
    }

    protected function term(string $code): Term
    {
        return Term::query()->where('code', $code)->first()
            ?? throw new InvalidDataPackage("no existe el periodo {$code}");
    }

    protected function modality(string $code): Modality
    {
        return Modality::query()->where('code', $code)->first()
            ?? throw new InvalidDataPackage("no existe la modalidad {$code}");
    }

    protected function department(string $code): Department
    {
        return Department::query()->where('code', $code)->first()
            ?? throw new InvalidDataPackage("no existe el departamento {$code}");
    }

    /**
     * Por RFC, también si está dado de baja: la Action dice si puede o no hacer algo con él.
     */
    protected function teacher(string $rfc): Teacher
    {
        return Teacher::withTrashed()->where('rfc', mb_strtoupper(trim($rfc)))->first()
            ?? throw new InvalidDataPackage("no existe el docente {$rfc}");
    }

    /**
     * @param  array{materia: string, codigo: string, campus?: string|null}  $key
     */
    protected function group(Term $term, array $key): Group
    {
        $label = "{$key['materia']} {$key['codigo']}";
        $subject = Subject::withTrashed()->where('code', $key['materia'])->first()
            ?? throw new InvalidDataPackage("no existe la materia {$key['materia']}");

        $groups = Group::query()->active()
            ->where('term_id', $term->getKey())
            ->where('subject_id', $subject->getKey())
            ->where('code', $key['codigo'])
            ->limit(2)
            ->get();

        if ($groups->count() !== 1) {
            throw new InvalidDataPackage($groups->isEmpty()
                ? "no existe el grupo {$label} en {$term->code}"
                : "hay más de un grupo {$label} en {$term->code}");
        }

        $group = $groups->sole();
        $campus = $key['campus'] ?? null;

        if ($campus !== null && Campus::withTrashed()->whereKey($group->campus_id)->value('code') !== $campus) {
            throw new InvalidDataPackage("el grupo {$label} de {$term->code} no es del campus {$campus}");
        }

        return $group;
    }

    /**
     * El salón por su código, en el campus del grupo.
     */
    protected function room(Group $group, string $code): Room
    {
        return Room::query()->where('campus_id', $group->campus_id)->where('code', $code)->first()
            ?? throw new InvalidDataPackage("no existe el salón {$code} en el campus del grupo {$group->code}");
    }

    protected static function groupLabel(Group $group): string
    {
        return Subject::withTrashed()->whereKey($group->subject_id)->value('code')." {$group->code}";
    }
}
