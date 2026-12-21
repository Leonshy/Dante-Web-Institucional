<?php

namespace App\Models;

use App\Models\Concerns\HasAuditing;
use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

#[Fillable(['key', 'name'])]
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasAuditing, HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => self::forgetCache());
        static::deleted(fn () => self::forgetCache());
    }

    /**
     * @return HasMany<MenuItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->whereNull('parent_id')->orderBy('sort_order');
    }

    /**
     * Estructura consumida por `site-header`/`site-footer` — mismo formato de
     * array que antes servía `config('navigation.*')`, para no tocar las
     * vistas al pasar del archivo fijo al menú administrable desde el panel.
     *
     * @return array<int, array{label: string, url: string, linkable: bool, children: array<int, array{label: string, url: string}>}>
     */
    public static function renderTree(string $key): array
    {
        // Se cachea por idioma: las etiquetas son traducibles y el menú se
        // renderiza en cada página (header y footer). Se invalida al guardar
        // un menú, un ítem o una página (ver `forgetCache()`).
        return Cache::remember(
            self::cacheKey($key, app()->getLocale()),
            self::CACHE_TTL_SECONDS,
            fn () => self::buildTree($key),
        );
    }

    public const CACHE_TTL_SECONDS = 600;

    private static function cacheKey(string $key, string $locale): string
    {
        return "menu_tree:{$locale}:{$key}";
    }

    /** Borra el árbol cacheado de todos los menús en todos los idiomas. */
    public static function forgetCache(): void
    {
        foreach (self::query()->pluck('key') as $key) {
            foreach (['es', 'it'] as $locale) {
                Cache::forget(self::cacheKey($key, $locale));
            }
        }
    }

    /**
     * @return array<int, array{label: string, url: string, linkable: bool, children: array<int, array{label: string, url: string}>}>
     */
    private static function buildTree(string $key): array
    {
        $menu = self::query()
            ->where('key', $key)
            ->with([
                'items' => fn ($query) => $query->where('is_active', true),
                'items.linkable',
                'items.children' => fn ($query) => $query->where('is_active', true),
                'items.children.linkable',
            ])
            ->first();

        if (! $menu) {
            return [];
        }

        return $menu->items->map(fn (MenuItem $item) => [
            'label' => $item->label,
            'url' => $item->resolvedUrl(),
            'linkable' => $item->resolvedUrl() !== '#',
            'children' => $item->children->map(fn (MenuItem $child) => [
                'label' => $child->label,
                'url' => $child->resolvedUrl(),
            ])->all(),
        ])->all();
    }
}
