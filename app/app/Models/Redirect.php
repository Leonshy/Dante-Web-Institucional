<?php

namespace App\Models;

use App\Models\Concerns\HasAuditing;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

#[Fillable(['from_path', 'to_path', 'status_code', 'hits', 'last_hit_at', 'is_active'])]
class Redirect extends Model
{
    use HasAuditing, HasFactory;

    public const CACHE_KEY = 'redirects:active_map';

    /**
     * Mapa origen => [id, destino, código] de las redirecciones activas. El
     * middleware lo consulta en cada petición pública: se cachea 10 minutos y
     * se invalida al editar una redirección (los contadores de visitas no
     * cuentan, o cada redirección vaciaría el caché).
     *
     * @return array<string, array{id: int, to: string, status: int}>
     */
    public static function activeMap(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, fn () => self::query()
            ->where('is_active', true)
            ->get(['id', 'from_path', 'to_path', 'status_code'])
            ->mapWithKeys(fn (self $r) => [$r->from_path => ['id' => $r->id, 'to' => $r->to_path, 'status' => (int) $r->status_code]])
            ->all());
    }

    protected static function booted(): void
    {
        static::saved(function (self $redirect): void {
            if ($redirect->wasRecentlyCreated || $redirect->wasChanged(['from_path', 'to_path', 'status_code', 'is_active'])) {
                Cache::forget(self::CACHE_KEY);
            }
        });

        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_hit_at' => 'datetime',
        ];
    }

    public function registerHit(): void
    {
        $this->increment('hits');
        $this->update(['last_hit_at' => now()]);
    }
}
