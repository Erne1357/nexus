<?php

namespace Tests\Fixtures\DataPackages;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Trabajo de prueba de SettingOperation: deja una marca en la caché cuando corre (SettingOperation::jobKey()).
 */
final class SettingChangedJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $key) {}

    public function handle(): void
    {
        Cache::forever(SettingOperation::jobKey($this->key), true);
    }
}
