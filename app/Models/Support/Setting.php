<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Ajustes del módulo (clave/valor). Los valores por defecto viven aquí,
 * así el módulo funciona aunque la tabla esté vacía.
 */
class Setting extends Model
{
    protected $table = 'support_settings';

    protected $fillable = ['key', 'value'];

    private const CACHE_KEY = 'support.settings';

    public const DEFAULTS = [
        'reopen_window_days' => 3,
        'close_reminder_hours' => 24,
        'unassigned_escalation_hours' => 4,
        'max_reopens' => 3,
        'business_days' => '1,2,3,4,5',   // 1 = lunes ... 7 = domingo
        'business_hours_start' => '08:00',
        'business_hours_end' => '18:00',
        'sla_resolution_hours_low' => 120,
        'sla_resolution_hours_medium' => 72,
        'sla_resolution_hours_high' => 24,
        'sla_resolution_hours_urgent' => 4,
        'attachments_max_kb' => 10240,
        'attachments_max_files' => 5,
    ];

    /** Valor guardado, o el por defecto del módulo, o `$default` si la clave no existe en ninguno. */
    public static function get(string $key, mixed $default = null): mixed
    {
        return self::loadAll()[$key] ?? (self::DEFAULTS[$key] ?? $default);
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private static function loadAll(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, fn () => static::query()->pluck('value', 'key')->all());
    }
}
