<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Caché de los listados de catálogos con invalidación por versión.
 *
 * Cada catálogo tiene un token de versión; la clave de cada listado lo incluye
 * junto con sus parámetros (búsqueda, página, tamaño). Invalidar = cambiar el
 * token, con lo que todas las variantes quedan obsoletas a la vez y caducan
 * solas por TTL. No usa tags, así que funciona con Redis, database, file o array.
 */
final class CatalogCache
{
    /**
     * @template TValue
     *
     * @param  array<string, scalar|null>  $params
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public function remember(string $catalog, array $params, Closure $callback): mixed
    {
        ksort($params);
        $key = sprintf(
            'catalog:%s:%s:%s',
            $catalog,
            $this->version($catalog),
            hash('sha256', (string) json_encode($params)),
        );

        return Cache::remember($key, $this->ttl(), $callback);
    }

    public function invalidate(string $catalog): void
    {
        Cache::forever($this->versionKey($catalog), (string) Str::uuid());
    }

    private function version(string $catalog): string
    {
        return (string) Cache::rememberForever($this->versionKey($catalog), static fn (): string => (string) Str::uuid());
    }

    private function versionKey(string $catalog): string
    {
        return "catalog:{$catalog}:version";
    }

    private function ttl(): int
    {
        return max(1, (int) config('biblioteca.cache.catalog_ttl_seconds'));
    }
}
