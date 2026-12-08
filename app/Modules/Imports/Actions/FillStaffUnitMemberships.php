<?php

namespace App\Modules\Imports\Actions;

use App\Modules\Core\Enums\MembershipSource;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Models\User;
use App\Modules\Imports\Sii\AreaUnits;
use App\Modules\Imports\Sii\TeacherRoster;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Llena la adscripción del personal (CO-13, `staff_unit_memberships`) desde `sii_archivo.docentes`: cada renglón da a la
 * persona con cuenta cuyo usuario es su RFC una adscripción `sii` a la unidad de su `clave_area` (AreaUnits, del
 * organigrama curado). Solo agrega las que faltan: nunca toca una que ya existe, activa o quitada por el admin, así que
 * correrla dos veces no cambia nada y no regresa lo que el admin quitó. Con `$dryRun` solo cuenta. Cada adscripción nueva
 * deja bitácora sobre la persona. Los datos salen de la base, no del código.
 */
final class FillStaffUnitMemberships
{
    public const string TABLE = 'sii_archivo.docentes';

    /**
     * @return array{added: int, already: int, no_account: int, unmapped: int}
     *                                                                         added: adscripciones nuevas (o que se crearían); already: las que ya estaban (activas o quitadas);
     *                                                                         no_account: renglones sin cuenta en Nexus con ese RFC; unmapped: renglones de un área sin unidad en Nexus.
     */
    public function handle(bool $dryRun = false, string $curated = AreaUnits::CURATED): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            throw new RuntimeException('No existe '.self::TABLE.': corre antes imports:migrate-sii.');
        }

        $codes = AreaUnits::fromCsv($curated);
        $units = OrgUnit::query()->whereIn('code', array_values(array_unique($codes)))->pluck('id', 'code');
        $rows = DB::table(self::TABLE)->orderBy('_linea')->get(['rfc', 'clave_area']);
        $rfcs = $rows->map(fn (object $row): string => TeacherRoster::normalizeRfc((string) $row->rfc))->unique()->values()->all();
        $users = User::query()->whereIn('username', $rfcs)->pluck('id', 'username');

        $pairs = [];
        $noAccount = 0;
        $unmapped = 0;

        foreach ($rows as $row) {
            $unitId = $units[$codes[trim((string) $row->clave_area)] ?? ''] ?? null;

            if ($unitId === null) {
                $unmapped++;

                continue;
            }

            $userId = $users[TeacherRoster::normalizeRfc((string) $row->rfc)] ?? null;

            if ($userId === null) {
                $noAccount++;

                continue;
            }

            $pairs["{$userId}|{$unitId}"] = ['user_id' => $userId, 'org_unit_id' => $unitId];
        }

        $added = 0;
        $already = 0;

        $write = function () use ($pairs, $dryRun, &$added, &$already): void {
            $existing = StaffUnitMembership::query()
                ->whereIn('user_id', array_unique(array_column($pairs, 'user_id')))
                ->get(['user_id', 'org_unit_id'])
                ->mapWithKeys(fn (StaffUnitMembership $membership): array => ["{$membership->user_id}|{$membership->org_unit_id}" => true]);

            foreach ($pairs as $key => $pair) {
                if (isset($existing[$key])) {
                    $already++;

                    continue;
                }

                $added++;

                if ($dryRun) {
                    continue;
                }

                $membership = StaffUnitMembership::query()->create([...$pair, 'source' => MembershipSource::Sii, 'is_active' => true]);
                $membership->load('user:id,name', 'orgUnit:id,name');

                activity()
                    ->performedOn($membership->user)
                    ->event(ActivityEvent::Updated)
                    ->withProperties(['org_unit_id' => $membership->org_unit_id, 'source' => MembershipSource::Sii->value])
                    ->log("Adscribió a {$membership->user->name} a {$membership->orgUnit->name} desde el SII");
            }
        };

        $dryRun ? $write() : DB::transaction($write);

        return ['added' => $added, 'already' => $already, 'no_account' => $noAccount, 'unmapped' => $unmapped];
    }
}
