<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * AC-26: el usuario (`users.username`) siempre va en mayúsculas. Hasta ahora era libre: el admin y las cuentas de prueba
 * nacieron en minúsculas y el login comparaba el texto tal cual.
 *
 * up() revisa primero los usuarios que chocarían sin distinguir mayúsculas. Si hay, se detiene con un RuntimeException
 * que lista sus ids y no toca ningún dato. Si no, pasa a mayúsculas los que no lo están (un UPDATE genérico, sin datos
 * literales) y agrega el CHECK `users_username_uppercase` (`username = upper(username)`), que ya no deja guardar otro.
 * El CHECK se valida de una vez porque el UPDATE de antes ya dejó todas las filas en regla.
 *
 * La bitácora es inmutable: sus textos conservan el usuario como estaba. Un enlace de restablecimiento ya emitido sigue
 * sirviendo, porque la búsqueda normaliza el usuario que trae.
 *
 * Despliegue: la migración corre mientras la versión anterior todavía atiende; durante ese minuto el código viejo busca
 * `admin` en minúsculas y no lo encuentra hasta que arranca la versión nueva.
 *
 * down() quita el CHECK; los usuarios se quedan en mayúsculas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $colliding = DB::table('users')
            ->whereIn(DB::raw('upper(username)'), fn ($query) => $query
                ->from('users')
                ->selectRaw('upper(username)')
                ->groupByRaw('upper(username)')
                ->havingRaw('count(*) > 1'))
            ->orderBy('id')
            ->pluck('id');

        if ($colliding->isNotEmpty()) {
            throw new RuntimeException(sprintf(
                'Hay %d usuarios cuyo username se repite sin distinguir mayúsculas (users_username_uppercase): %s. Corrige o da de baja los repetidos antes de migrar.',
                $colliding->count(),
                $colliding->implode(', '),
            ));
        }

        DB::table('users')->whereRaw('username <> upper(username)')->update(['username' => DB::raw('upper(username)')]);

        DB::statement('alter table users add constraint users_username_uppercase check (username = upper(username))');
    }

    public function down(): void
    {
        DB::statement('alter table users drop constraint if exists users_username_uppercase');
    }
};
