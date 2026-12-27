<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\PieceFile;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Genera una URL de descarga de vida corta:
 *   - Disco con driver "s3" (AWS S3 o Cloudflare R2): URL temporal firmada del proveedor.
 *   - Cualquier otro (local): ruta firmada de Laravel que sirve el archivo (files.stream).
 * Se usa el disco guardado en el registro, no el configurado hoy.
 */
final class CreatePieceFileDownloadUrlAction
{
    /**
     * @return array{url: string, expires_at: CarbonInterface}
     */
    public function execute(PieceFile $file): array
    {
        $expiresAt = now()->addMinutes(max(1, (int) config('biblioteca.files.download_ttl_minutes')));

        if (config("filesystems.disks.{$file->disk}.driver") === 's3') {
            $url = Storage::disk($file->disk)->temporaryUrl($file->file_path, $expiresAt, [
                'ResponseContentDisposition' => 'attachment; filename="'.$file->downloadName().'"',
            ]);
        } else {
            $url = URL::temporarySignedRoute('api.v1.files.stream', $expiresAt, ['file' => $file->id]);
        }

        return ['url' => $url, 'expires_at' => $expiresAt];
    }
}
