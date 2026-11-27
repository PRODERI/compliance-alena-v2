<?php

namespace App\Models;

use App\Enums\Catalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Ítem de un catálogo de negocio (ver App\Enums\Catalog).
 *
 * @property Catalog $catalog
 * @property array<string, mixed>|null $settings
 */
#[Fillable(['catalog', 'value', 'label', 'color', 'sort_order', 'is_active', 'is_default', 'settings'])]
class CatalogItem extends Model
{
    protected function casts(): array
    {
        return [
            'catalog' => Catalog::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item) {
            if ($item->is_default) {
                self::query()->where('catalog', $item->catalog)
                    ->when($item->exists, fn (Builder $query) => $query->whereKeyNot($item->getKey()))
                    ->update(['is_default' => false]);
            }
        });
        static::saved(fn (self $item) => Cache::forget(self::cacheKey($item->catalog)));
        static::deleted(fn (self $item) => Cache::forget(self::cacheKey($item->catalog)));
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function of(Builder $query, Catalog $catalog): void
    {
        $query->where('catalog', $catalog->value)->orderBy('sort_order')->orderBy('label');
    }

    /**
     * Ítems activos del catálogo, en caché hasta que alguno cambie.
     *
     * @return Collection<int, self>
     */
    public static function active(Catalog $catalog): Collection
    {
        // Se guardan filas planas: Laravel 13 no deserializa objetos desde la caché.
        $rows = Cache::rememberForever(
            self::cacheKey($catalog),
            fn () => self::query()->of($catalog)->where('is_active', true)->toBase()->get()
                ->map(fn (object $row) => (array) $row)->all(),
        );

        return self::hydrate($rows);
    }

    /**
     * Opciones para selects: valor guardado → etiqueta.
     *
     * @return array<string, string>
     */
    public static function options(Catalog $catalog): array
    {
        return self::active($catalog)->pluck('label', 'value')->all();
    }

    /** @return list<string> */
    public static function values(Catalog $catalog): array
    {
        return self::active($catalog)->pluck('value')->values()->all();
    }

    public static function defaultValue(Catalog $catalog): ?string
    {
        return self::active($catalog)->firstWhere('is_default', true)?->value;
    }

    public static function item(Catalog $catalog, ?string $value): ?self
    {
        return $value === null ? null : self::active($catalog)->firstWhere('value', $value);
    }

    public static function labelFor(Catalog $catalog, ?string $value): ?string
    {
        return self::item($catalog, $value)->label ?? $value;
    }

    public static function colorFor(Catalog $catalog, ?string $value): string
    {
        return self::item($catalog, $value)->color ?? 'gray';
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }

    private static function cacheKey(Catalog $catalog): string
    {
        return "catalog_items.{$catalog->value}";
    }
}
