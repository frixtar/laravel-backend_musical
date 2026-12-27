<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\CatalogCache;
use Illuminate\Database\Eloquent\Model;

/**
 * Invalida la caché del listado del catálogo (clave = nombre de la tabla)
 * cuando un registro se crea, modifica o elimina. Se ejecuta tras el commit
 * para que una lectura concurrente no vuelva a cachear datos sin confirmar.
 *
 * Los cambios hechos por SQL directo (Liquibase, consultas masivas) no
 * disparan eventos: en ese caso hay que vaciar la caché manualmente.
 */
trait InvalidatesCatalogCache
{
    public static function bootInvalidatesCatalogCache(): void
    {
        $invalidate = static function (Model $model): void {
            $catalog = $model->getTable();

            $model->getConnection()->afterCommit(
                static fn () => app(CatalogCache::class)->invalidate($catalog),
            );
        };

        static::saved($invalidate);
        static::deleted($invalidate);
    }
}
