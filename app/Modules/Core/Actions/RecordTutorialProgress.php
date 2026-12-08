<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Enums\TutorialStatus;
use App\Modules\Core\Models\TutorialProgress;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * TU-05: guarda hasta dónde llegó el usuario en un tutorial (o en el aviso del primer ingreso, TU-06): lo empezó, lo
 * terminó o lo dejó para después, y el último paso. Un renglón por usuario y llave. «Terminado» no se pierde: si lo
 * vuelve a empezar, solo cambia el paso. No va a la bitácora: no es un dato académico ni cambia lo que ve nadie más
 * (supuesto por confirmar).
 */
final class RecordTutorialProgress
{
    public function handle(User $user, string $tutorial, TutorialStatus $status, ?int $step = null): TutorialProgress
    {
        return DB::transaction(function () use ($user, $tutorial, $status, $step): TutorialProgress {
            $progress = TutorialProgress::query()->lockForUpdate()->firstOrNew(['user_id' => $user->getKey(), 'tutorial' => $tutorial]);
            $completed = $progress->status === TutorialStatus::Completed;
            $now = now();

            $progress->status = $completed ? TutorialStatus::Completed : $status;
            $progress->step = $step ?? $progress->step;
            $progress->started_at ??= $status === TutorialStatus::Dismissed ? null : $now;

            if ($status === TutorialStatus::Completed) {
                $progress->completed_at ??= $now;
            }

            if ($status === TutorialStatus::Dismissed) {
                $progress->dismissed_at ??= $now;
            }

            $progress->save();

            return $progress;
        });
    }
}
