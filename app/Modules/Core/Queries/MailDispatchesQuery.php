<?php

namespace App\Modules\Core\Queries;

use App\Modules\Core\Enums\MailStatus;
use App\Modules\Core\Mail\Dispatch\MailDispatch;
use App\Modules\Core\Mail\Dispatch\MailDispatchKind;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\MailDispatchState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * La pestaña «Envíos» de «Correos y colas» (1.162): los envíos del catálogo (MailDispatchRegistry) por área, en el orden
 * de declaración, cada uno con su interruptor, su último envío y cuántos salieron en 30 días (de `mail_log.dispatch`,
 * solo los `sent`, en una sola consulta agrupada) y quién lo cambió por última vez. El catálogo no está en la base, así
 * que el texto se busca en PHP, sin distinguir mayúsculas ni acentos, en nombre, disparo y destinatarios.
 */
final class MailDispatchesQuery
{
    /** Lo leído de la base en esta instancia (una por petición, no se comparte): las dos consultas corren una sola vez. */
    private ?array $rows = null;

    public function __construct(private readonly MailDispatchRegistry $registry) {}

    /**
     * @return array<string, list<array{dispatch: MailDispatch, enabled: bool, lastSentAt: ?CarbonImmutable, sentLast30Days: int, updatedBy: ?string, updatedAt: ?CarbonImmutable}>>
     */
    public function forTable(string $search = '', ?MailDispatchKind $kind = null, ?bool $enabled = null): array
    {
        $rows = $this->rows();
        $term = $this->fold($search);
        $groups = [];

        foreach ($this->registry->areas() as $area => $dispatches) {
            foreach ($dispatches as $dispatch) {
                $row = $rows[$dispatch->key];

                if (($kind !== null && $dispatch->kind !== $kind)
                    || ($enabled !== null && $row['enabled'] !== $enabled)
                    || ($term !== '' && ! str_contains($this->fold("{$dispatch->name} {$dispatch->trigger} {$dispatch->recipients}"), $term))) {
                    continue;
                }

                $groups[$area][] = ['dispatch' => $dispatch, ...$row];
            }
        }

        return $groups;
    }

    /**
     * Cuántos envíos del catálogo están encendidos y cuántos hay.
     *
     * @return array{on: int, total: int}
     */
    public function counts(): array
    {
        $on = array_filter($this->rows(), fn (array $row): bool => $row['enabled']);

        return ['on' => count($on), 'total' => count($this->registry->all())];
    }

    /**
     * Cuántos envíos encendidos hay en cada área, con o sin filtro.
     *
     * @return array<string, int>
     */
    public function onByArea(): array
    {
        $rows = $this->rows();

        return array_map(fn (array $dispatches): int => count(array_filter($dispatches, fn (MailDispatch $dispatch): bool => $rows[$dispatch->key]['enabled'])), $this->registry->areas());
    }

    /**
     * @return array{enabled: bool, lastSentAt: ?CarbonImmutable, sentLast30Days: int, updatedBy: ?string, updatedAt: ?CarbonImmutable}|null
     */
    public function find(string $key): ?array
    {
        return $this->registry->find($key) === null ? null : $this->rows()[$key];
    }

    /**
     * El estado de cada envío del catálogo por llave, con dos consultas: los interruptores (con quien los cambió) y los
     * correos enviados agrupados por envío.
     *
     * @return array<string, array{enabled: bool, lastSentAt: ?CarbonImmutable, sentLast30Days: int, updatedBy: ?string, updatedAt: ?CarbonImmutable}>
     */
    private function rows(): array
    {
        return $this->rows ??= $this->read();
    }

    /**
     * @return array<string, array{enabled: bool, lastSentAt: ?CarbonImmutable, sentLast30Days: int, updatedBy: ?string, updatedAt: ?CarbonImmutable}>
     */
    private function read(): array
    {
        $states = MailDispatchState::query()
            ->leftJoin('users', 'users.id', '=', 'mail_dispatches.updated_by')
            ->get(['mail_dispatches.key', 'mail_dispatches.enabled', 'mail_dispatches.updated_at', 'users.name as updated_by_name'])
            ->keyBy('key');

        $since = now()->subDays(30);
        $sent = DB::table('mail_log')
            ->where('status', MailStatus::Sent->value)
            ->whereNotNull('dispatch')
            ->groupBy('dispatch')
            ->selectRaw('dispatch, max(sent_at) as last_sent_at, count(*) filter (where sent_at >= ?) as last_30', [$since])
            ->get()
            ->keyBy('dispatch');

        $rows = [];

        foreach ($this->registry->all() as $dispatch) {
            $state = $states->get($dispatch->key);
            $mail = $sent->get($dispatch->key);

            $rows[$dispatch->key] = [
                'enabled' => (bool) $state?->enabled,
                'lastSentAt' => $mail?->last_sent_at === null ? null : CarbonImmutable::parse($mail->last_sent_at)->setTimezone(config('app.timezone')),
                'sentLast30Days' => (int) ($mail?->last_30 ?? 0),
                'updatedBy' => $state?->updated_by_name,
                'updatedAt' => $state?->updated_at === null ? null : CarbonImmutable::instance($state->updated_at)->setTimezone(config('app.timezone')),
            ];
        }

        return $rows;
    }

    private function fold(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }
}
