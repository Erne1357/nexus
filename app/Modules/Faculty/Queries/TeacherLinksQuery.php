<?php

namespace App\Modules\Faculty\Queries;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * El enlace del nombre de un docente en la carga (LV-02): su ficha (`faculty.teachers.show`) solo para quien la puede
 * abrir, con la misma regla que la página (TeacherPolicy `view`, que pide sus adscripciones). Trae a los docentes de una
 * vez con sus adscripciones, así una lista larga no hace una consulta por renglón. Lo registra FacultyServiceProvider en
 * EntityLinks de Core.
 */
final class TeacherLinksQuery
{
    /**
     * @param  list<string>  $ids
     * @return array<string, string> la URL de la ficha de cada docente que `$user` puede ver
     */
    public function urls(array $ids, User $user): array
    {
        $ids = array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id)));

        if ($ids === []) {
            return [];
        }

        $gate = Gate::forUser($user);

        return Teacher::query()->with('adscriptions')->whereIn('id', $ids)->get()
            ->filter(fn (Teacher $teacher): bool => $gate->allows('view', $teacher))
            ->mapWithKeys(fn (Teacher $teacher): array => [$teacher->id => route('faculty.teachers.show', $teacher->id)])
            ->all();
    }
}
