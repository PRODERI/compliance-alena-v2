<?php

namespace App\Models\Assistant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Ajustes del asistente (clave/valor) que cambia Root desde Configuración → Asistente. Lo que no esté
 * guardado usa defaults(), así el asistente funciona aunque la tabla esté vacía.
 */
class Setting extends Model
{
    protected $table = 'assistant_settings';

    protected $fillable = ['key', 'value'];

    private const CACHE_KEY = 'assistant.settings';

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'provider' => 'openai',
            'model' => (string) config('assistant.providers.openai.default_model'),
            'system_prompt' => __('assistant.default_prompt'),
            'nudge_enabled' => true,
            'nudge_every_minutes' => 10,
            'nudge_visible_seconds' => 8,
            'nudge_text' => __('assistant.default_nudge'),
            'hourly_limit' => 30,
            'retention_days' => 180,
            'auto_close_minutes' => 10,
            'closing_text' => __('assistant.default_closing'),
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::loadAll()[$key] ?? (self::defaults()[$key] ?? $default);
    }

    public static function bool(string $key): bool
    {
        return filter_var(self::get($key), FILTER_VALIDATE_BOOLEAN);
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Clave de API del proveedor: la guardada aquí (cifrada con APP_KEY) o, si no hay, la del .env. Si la guardada
     * no se puede descifrar (por ejemplo, cambió APP_KEY), se trata como si no existiera.
     */
    public static function apiKey(string $provider): ?string
    {
        return self::storedApiKey($provider) ?? (filled($env = config("assistant.providers.{$provider}.key")) ? (string) $env : null);
    }

    public static function storedApiKey(string $provider): ?string
    {
        $encrypted = self::loadAll()["api_key_{$provider}"] ?? null;

        return filled($encrypted) ? rescue(fn () => Crypt::decryptString((string) $encrypted), null, report: false) : null;
    }

    public static function setApiKey(string $provider, ?string $key): void
    {
        if (blank($key)) {
            static::query()->where('key', "api_key_{$provider}")->delete();
            Cache::forget(self::CACHE_KEY);

            return;
        }

        self::set("api_key_{$provider}", Crypt::encryptString(trim($key)));
    }

    /** @return array<string, mixed> */
    private static function loadAll(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, fn () => static::query()->pluck('value', 'key')->all());
    }
}
