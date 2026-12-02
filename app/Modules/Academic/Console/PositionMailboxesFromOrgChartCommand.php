<?php

namespace App\Modules\Academic\Console;

use App\Modules\Academic\Actions\UpdateDepartmentContact;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\SavePositionMailbox;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\PositionMailbox;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\InstitutionalMail;
use App\Modules\Core\Rules\RoleAssignmentRules;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Comando de una sola vez (CE-02, tarea 1.100): carga los correos de las jefaturas del organigrama oficial desde un CSV
 * (`area,titular,correo`) que vive fuera del repositorio, en `storage/app/imports/`. Por cada área ubica su unidad en el
 * Organigrama de Nexus (sin distinguir acentos, mayúsculas ni signos, y sin el «Departamento de» ni el «Ingeniería» del
 * nombre) y deja el buzón de su puesto titular (RoleAssignmentRules::titularRoleOf(): el directivo de la Dirección y de
 * las subdirecciones, la Subdirección Académica, la jefatura de lo demás) con ese correo. Si la unidad es un
 * departamento académico, también `departments.email`, cuando está vacío. El nombre del titular del archivo no se usa.
 *
 * Es idempotente y no pisa: un puesto que ya tiene otro buzón activo, un departamento con otro correo, un correo que no
 * es institucional (CE-01) o ya es el buzón de otro puesto, y un área que no existe en el Organigrama (o que coincide con varias
 * unidades) se reportan y no se tocan. Nunca crea unidades. Escribe con SavePositionMailbox y UpdateDepartmentContact
 * (bitácora). Con `--dry-run` solo cuenta y dice qué haría por fila.
 *
 *     php artisan academic:position-mailboxes-from-org-chart --dry-run --no-interaction
 *     php artisan academic:position-mailboxes-from-org-chart --file=correos-jefaturas.csv --user=<usuario del admin> --no-interaction
 */
final class PositionMailboxesFromOrgChartCommand extends Command
{
    /** Áreas del organigrama oficial cuyo nombre en Nexus es otro (llaves ya normalizadas). */
    private const array ALIASES = [
        'industrial y logistica' => 'industrial',
    ];

    protected $signature = 'academic:position-mailboxes-from-org-chart
        {--file=correos-jefaturas.csv : CSV area,titular,correo, dentro de storage/app/imports/}
        {--dry-run : Solo cuenta lo que haría, sin escribir}
        {--user= : Usuario del admin que queda en la bitácora}';

    protected $description = 'Carga los correos de las jefaturas del organigrama oficial como buzones de puesto (CE-02)';

    public function handle(SavePositionMailbox $save, UpdateDepartmentContact $contact, RoleAssignmentRules $rules): int
    {
        $actor = null;

        if (($username = $this->option('user')) !== null) {
            $actor = User::query()->where('username', $username)->first();

            if ($actor === null) {
                $this->error("No existe el usuario {$username}.");

                return self::FAILURE;
            }
        }

        $path = storage_path('app/imports/'.basename((string) $this->option('file')));
        $areas = $this->readCsv($path);

        if ($areas === null) {
            $this->error('No encuentro el archivo '.$path.'.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $index = $this->unitIndex();
        $rows = [];
        $counts = ['crear' => 0, 'ya estaba' => 0, 'omitido' => 0, 'correo del departamento' => 0];

        foreach ($areas as ['area' => $area, 'email' => $email]) {
            $matches = $index[self::ALIASES[$this->key($area)] ?? $this->key($area)] ?? collect();
            $reason = $this->unitProblem($matches, $email);
            $unit = $reason === null ? $matches->first() : null;
            $role = $unit === null ? null : $rules->titularRoleOf($unit);

            if ($unit !== null && $role === null) {
                $reason = 'su unidad no tiene puesto titular';
            }

            if ($reason !== null) {
                $counts['omitido']++;
                $rows[] = [$area, $matches->count() === 1 ? $matches->first()->code : '—', $email === '' ? '—' : $email, "Omitida: {$reason}"];

                continue;
            }

            [$text, $kind] = $this->planMailbox($role, $unit, $email);

            if ($kind === 'crear' && ! $dryRun) {
                try {
                    $save->handle(['role' => $role->value, 'org_unit_id' => $unit->getKey(), 'email' => $email], null, $actor);
                    $text = 'Buzón creado';
                } catch (ValidationException $e) {
                    [$text, $kind] = ['Omitido: '.collect($e->errors())->flatten()->first(), 'omitido'];
                }
            }

            [$deptText, $deptKind] = $this->planDepartment($unit, $email);

            if ($deptKind === 'correo del departamento' && ! $dryRun) {
                $contact->handle(Department::query()->findOrFail($unit->getKey()), ['email' => $email]);
                $deptText = 'Correo del departamento escrito';
            }

            $counts[$kind]++;
            $deptKind === 'correo del departamento' && $counts[$deptKind]++;
            $rows[] = [$area, $unit->code, $email, trim($role->label().': '.$text.($deptText === '' ? '' : ' · '.$deptText))];
        }

        $this->table(['Área', 'Unidad', 'Correo', 'Resultado'], $rows);
        $this->info(($dryRun ? 'Sin escribir (--dry-run). ' : '').'Áreas: '.count($areas)." · Buzones por crear: {$counts['crear']} · Ya tenían ese buzón: {$counts['ya estaba']} · Omitidas: {$counts['omitido']} · Correos de departamento por escribir: {$counts['correo del departamento']}.");

        return self::SUCCESS;
    }

    /**
     * @return list<array{area: string, email: string}>|null null si no hay archivo
     */
    private function readCsv(string $path): ?array
    {
        if (! is_file($path) || ($handle = fopen($path, 'r')) === false) {
            return null;
        }

        $areas = [];
        $header = null;

        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $row = array_map(fn (?string $cell): string => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)), $row);

            if ($row === [''] || $row === []) {
                continue;
            }

            if ($header === null) {
                $header = array_map(fn (string $name): string => mb_strtolower($name), $row);

                continue;
            }

            $data = array_combine($header, array_pad($row, count($header), ''));
            $areas[] = ['area' => (string) ($data['area'] ?? ''), 'email' => mb_strtolower((string) ($data['correo'] ?? ''))];
        }

        fclose($handle);

        return $areas;
    }

    /**
     * Las unidades activas por llave de nombre: el nombre completo y sin su «Departamento de» o «Ingeniería».
     *
     * @return array<string, Collection<int, OrgUnit>>
     */
    private function unitIndex(): array
    {
        $index = [];

        foreach (OrgUnit::query()->where('is_active', true)->orderBy('code')->get() as $unit) {
            $full = $this->key($unit->name);

            foreach (array_unique([$full, preg_replace('/^(departamento de|ingenieria) /', '', $full)]) as $key) {
                $index[$key] ??= collect();
                $index[$key]->push($unit);
            }
        }

        return array_map(fn (Collection $units): Collection => $units->unique(fn (OrgUnit $unit) => $unit->getKey())->values(), $index);
    }

    /**
     * Sin acentos, en minúsculas, sin signos y con espacios sencillos.
     */
    private function key(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name))));
    }

    /**
     * Por qué el renglón no se puede aplicar, o null.
     *
     * @param  Collection<int, OrgUnit>  $matches
     */
    private function unitProblem(Collection $matches, string $email): ?string
    {
        return match (true) {
            $email === '' => 'no trae correo',
            ! InstitutionalMail::isInstitutional($email) => 'no es un correo institucional',
            $matches->isEmpty() => 'no existe en el Organigrama',
            $matches->count() > 1 => 'coincide con varias unidades ('.$matches->pluck('code')->implode(', ').')',
            default => null,
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function planMailbox(Role $role, OrgUnit $unit, string $email): array
    {
        $current = PositionMailbox::query()->active()->where('role', $role)->where('org_unit_id', $unit->getKey())
            ->whereNull('career_id')->whereNull('campus_id')->whereNull('modality_id')->value('email');

        $elsewhere = $current === null && PositionMailbox::query()->active()->where('email', $email)->exists();

        return match (true) {
            $current === $email => ['ya tenía ese buzón', 'ya estaba'],
            $current !== null => ["omitido, su puesto ya tiene el buzón {$current}", 'omitido'],
            $elsewhere => ['omitido, ese correo ya es el buzón de otro puesto', 'omitido'],
            default => ['por crear', 'crear'],
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function planDepartment(OrgUnit $unit, string $email): array
    {
        $department = Department::query()->find($unit->getKey());

        return match (true) {
            $department === null => ['', ''],
            blank($department->email) => ['correo del departamento por escribir', 'correo del departamento'],
            mb_strtolower(trim($department->email)) === $email => ['su departamento ya tenía ese correo', ''],
            default => ["su departamento ya tiene el correo {$department->email} (no se cambia)", ''],
        };
    }
}
