<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * El interruptor de un envío de correo (`mail_dispatches`): sin renglón, el envío está apagado. No es un catálogo, así
 * que no tiene borrado lógico.
 */
#[Fillable(['key', 'enabled', 'updated_by'])]
class MailDispatchState extends Model
{
    use HasUuids;

    protected $table = 'mail_dispatches';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
