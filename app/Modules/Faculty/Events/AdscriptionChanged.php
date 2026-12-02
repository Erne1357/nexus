<?php

namespace App\Modules\Faculty\Events;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\TeacherDepartment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Cambió una adscripción de un docente: se agregó o se restauró una que se había quitado (AddAdscription), o se
 * quitó con «Desasignar de <Departamento>» (RemoveAdscription; la que llega está borrada, y si era la principal, la
 * principal pasó a otra). Sale después del commit y trae a quien lo hizo (`actor`, null sin sesión) para quien lo escuche, aunque sea en un job.
 */
final class AdscriptionChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public TeacherDepartment $adscription, public ?User $actor = null) {}
}
