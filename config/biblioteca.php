<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Archivos de piezas
    |--------------------------------------------------------------------------
    |
    | disk: disco de config/filesystems.php donde se guardan (local, s3, r2…).
    |       Con un disco de driver "s3" (S3 o Cloudflare R2) la descarga usa
    |       URLs temporales firmadas del proveedor; con "local", una ruta
    |       firmada de Laravel que sirve el archivo de forma controlada.
    | max_size_kb: tamaño máximo por archivo, en kilobytes.
    | download_ttl_minutes: validez de las URLs de descarga.
    | max_per_piece: número máximo de archivos de una pieza.
    | quota_mb_per_user: total de megabytes que puede haber subido cada usuario
    |   (cuenta también los archivos de piezas borradas, que se conservan).
    |
    */

    'files' => [
        'disk' => env('PIECE_FILES_DISK', 'local'),
        'max_size_kb' => (int) env('PIECE_FILES_MAX_KB', 51200),
        'download_ttl_minutes' => (int) env('PIECE_FILES_URL_TTL', 10),
        'max_per_piece' => (int) env('PIECE_FILES_MAX_PER_PIECE', 20),
        'quota_mb_per_user' => (int) env('PIECE_FILES_USER_QUOTA_MB', 2048),
    ],

    /*
    |--------------------------------------------------------------------------
    | Caché de catálogos
    |--------------------------------------------------------------------------
    |
    | Los listados de géneros, instrumentos y etiquetas se guardan en el store
    | por defecto (CACHE_STORE: database, redis…) y se invalidan al crear,
    | modificar o eliminar un registro. El TTL limita la vida de las entradas
    | obsoletas tras una invalidación.
    |
    */

    'cache' => [
        'catalog_ttl_seconds' => (int) env('CATALOG_CACHE_TTL', 600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Límite de peticiones
    |--------------------------------------------------------------------------
    |
    | api_per_minute: peticiones por minuto a la API, por usuario autenticado
    |                 o por IP si no hay token válido. Login y registro tienen
    |                 además su propio límite (5/min por email + IP).
    | auth_per_ip_per_minute: tope de login + registro por IP, se envíe o no
    |                 token. Tenerlo en cuenta si muchos usuarios comparten IP
    |                 (NAT) y configurar trustProxies detrás de un proxy.
    |
    */

    'rate_limit' => [
        'api_per_minute' => (int) env('API_RATE_LIMIT', 120),
        'auth_per_ip_per_minute' => (int) env('AUTH_IP_RATE_LIMIT', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Buscador de piezas
    |--------------------------------------------------------------------------
    |
    | text_config: configuración de text search de PostgreSQL usada tanto al
    |              construir search_vector como al consultar. Si se cambia,
    |              hay que ejecutar `php artisan pieces:reindex`.
    | trigram_threshold: similitud mínima (pg_trgm) del título para el respaldo
    |              por trigramas cuando el texto completo no encuentra la pieza.
    |
    */

    'search' => [
        'text_config' => env('PIECE_SEARCH_CONFIG', 'spanish'),
        'trigram_threshold' => (float) env('PIECE_SEARCH_TRIGRAM_THRESHOLD', 0.25),
    ],

];
