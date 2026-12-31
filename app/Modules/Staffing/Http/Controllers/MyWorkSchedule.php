<?php

namespace App\Modules\Staffing\Http\Controllers;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Exports\WorkScheduleSheet;
use App\Modules\Staffing\Queries\MyLoadTerms;
use App\Modules\Staffing\Queries\WorkScheduleQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * El horario de trabajo del docente que entra, en PDF y para imprimir (HT-02). Siempre el suyo: no recibe de quién. El
 * periodo sigue la misma regla que «Carga Semestre Actual» (MyLoadTerms) y sin oferta del SII responde 404.
 */
final class MyWorkSchedule
{
    public function __invoke(Request $request, Actor $context, MyLoadTerms $terms, WorkScheduleQuery $query, WorkScheduleSheet $sheet): Response
    {
        $user = $context->user();
        abort_unless($user !== null && $context->allows(StaffingPermission::MyLoadView, Target::ownedBy((string) $user->getKey())), 403);

        $teacher = Teacher::query()->where('user_id', $user->getKey())->where('is_active', true)->first();
        $term = $terms->selected($context, $teacher, $request->string('periodo')->toString());
        $data = $teacher === null || $term === null ? null : $query->forTeacher($teacher, $term);
        abort_if($data === null, 404);

        return response($sheet->render($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="horario-'.Str::slug($term->name).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
