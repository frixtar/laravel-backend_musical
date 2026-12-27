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
    |
    */

    'files' => [
        'disk' => env('PIECE_FILES_DISK', 'local'),
        'max_size_kb' => (int) env('PIECE_FILES_MAX_KB', 51200),
        'download_ttl_minutes' => (int) env('PIECE_FILES_URL_TTL', 10),
    ],

];
