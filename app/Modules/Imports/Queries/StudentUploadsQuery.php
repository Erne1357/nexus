<?php

namespace App\Modules\Imports\Queries;

use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Imports\Enums\StudentUploadFinding;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lo que enseña «Alumnos y kárdex del SII» (tarea 1.237): cuántos alumnos hay, las subidas y la revisión de una.
 */
final class StudentUploadsQuery
{
    private const int LIMIT = 50;

    /**
     * @return Collection<int, StudentUpload>
     */
    public function uploads(): Collection
    {
        return StudentUpload::query()->with('user')->latest('created_at')->orderByDesc('id')->limit(self::LIMIT)->get();
    }

    public function find(string $id): ?StudentUpload
    {
        return KeyLookup::find(StudentUpload::query()->with('user'), $id);
    }

    /**
     * @return array{students: int, active: int, last: ?StudentUpload}
     */
    public function current(): array
    {
        $counts = Student::query()->toBase()->selectRaw('count(*) as students, count(*) filter (where is_active) as active')->first();

        return [
            'students' => (int) $counts->students,
            'active' => (int) $counts->active,
            'last' => StudentUpload::query()->where('status', StudentUploadStatus::Applied)->with('user')->latest('applied_at')->first(),
        ];
    }

    /**
     * Los errores o los avisos de la revisión, con su texto.
     *
     * @param  'errors'|'warnings'  $kind
     * @return list<array{code: string, label: string, count: int, sample: string}>
     */
    public function findings(StudentUpload $upload, string $kind): array
    {
        return array_map(fn (array $finding): array => [
            'code' => $finding['code'],
            'label' => StudentUploadFinding::tryFrom($finding['code'])?->label() ?? $finding['code'],
            'count' => $finding['count'],
            'sample' => implode('; ', $finding['sample']),
        ], $upload->summary[$kind] ?? []);
    }
}
