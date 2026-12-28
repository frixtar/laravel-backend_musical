<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Borra las filas caducadas de la caché cuando el store es "database".
 *
 * Ese store solo elimina una entrada caducada si se vuelve a leer su clave, y
 * los listados de catálogo cambian de clave al invalidarse (token de versión) o
 * según búsqueda y página: sin esta purga, sus filas caducadas no se recuperan.
 * Con Redis o Memcached no hace nada: esos stores ya expiran las claves solos.
 */
class PruneCatalogCacheCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'catalog:prune-cache';

    /**
     * @var string
     */
    protected $description = 'Borra las entradas caducadas de la caché en base de datos';

    public function handle(): int
    {
        $storeName = (string) config('cache.default');
        $store = Cache::store($storeName)->getStore();

        if (! $store instanceof DatabaseStore) {
            $this->info("El store {$storeName} expira sus claves solo; nada que purgar.");

            return self::SUCCESS;
        }

        $deleted = $store->getConnection()
            ->table((string) config("cache.stores.{$storeName}.table", 'cache'))
            ->where('expiration', '<=', now()->getTimestamp())
            ->delete();

        $this->info("Entradas caducadas borradas: {$deleted}.");

        return self::SUCCESS;
    }
}
