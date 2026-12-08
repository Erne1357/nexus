<?php

namespace Tests\Fixtures\DataPackages;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Tipo de operación de prueba (`fixture.setting`): deja una fila en `settings` con la llave `fixture.<clave>` y, si
 * cambia algo, avisa a quien corre el paquete (campana y correo), encola un trabajo y escribe en la caché, para probar que
 * el simulacro no deja salir nada. Con `usuario`, la clave tiene que existir.
 */
final class SettingOperation implements DataOperation
{
    public static function type(): string
    {
        return 'fixture.setting';
    }

    public static function summary(): string
    {
        return 'Deja un parámetro de prueba con un valor.';
    }

    public static function rules(): array
    {
        return [
            'clave' => ['required', 'string', 'regex:/^[a-z_]+$/'],
            'valor' => ['required', 'string'],
            'usuario' => ['nullable', 'string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        if (($fields['usuario'] ?? null) !== null && ! User::query()->where('username', $fields['usuario'])->exists()) {
            throw new InvalidDataPackage("no existe el usuario {$fields['usuario']}");
        }

        return new class("fixture.{$fields['clave']}", $fields['valor']) implements PreparedOperation
        {
            public function __construct(private readonly string $key, private readonly string $value) {}

            public function apply(User $actor): OperationOutcome
            {
                $setting = Setting::query()->where('scope', SettingScope::Global->value)->whereNull('scope_id')->where('key', $this->key)->first();

                if ($setting?->value === $this->value) {
                    return OperationOutcome::unchanged("{$this->key} ya vale {$this->value}");
                }

                Setting::query()->updateOrCreate(['scope' => SettingScope::Global->value, 'scope_id' => null, 'key' => $this->key], ['value' => $this->value]);

                activity()->causedBy($actor)->event('fixture_setting_changed')->log("Cambió {$this->key}");
                $actor->notify(new SettingChangedNotice($this->key));
                SettingChangedJob::dispatch($this->key);
                Cache::forever(SettingOperation::cacheKey($this->key), $this->value);

                return OperationOutcome::changed("{$this->key} vale {$this->value}");
            }
        };
    }

    public static function cacheKey(string $key): string
    {
        return "fixture-data-package:{$key}";
    }

    public static function jobKey(string $key): string
    {
        return "fixture-data-package-job:{$key}";
    }
}
