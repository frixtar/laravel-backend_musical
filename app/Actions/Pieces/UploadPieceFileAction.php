<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Enums\PieceFileType;
use App\Models\Piece;
use App\Models\PieceFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Guarda el archivo en el disco configurado (biblioteca.files.disk) con visibilidad
 * privada y registra sus datos en piece_files. Si el registro falla, borra el archivo.
 *
 * El archivo se guarda antes de bloquear la pieza (la escritura en disco puede ser
 * lenta). El registro se inserta solo tras releer la pieza bloqueada y reautorizar:
 * si entretanto se publicó y el autor ya no puede editarla, se rechaza y se borra
 * el archivo guardado. Lo mismo si la subida supera los topes de almacenamiento
 * (biblioteca.files.max_per_piece y quota_mb_per_user).
 */
final class UploadPieceFileAction
{
    public function __construct(private readonly LockPieceForWrite $lockPiece) {}

    public function execute(
        Piece $piece,
        User $user,
        UploadedFile $upload,
        PieceFileType $type,
        string $label,
        bool $isPublic,
    ): PieceFile {
        $disk = (string) config('biblioteca.files.disk');

        // Nombre aleatorio: nunca se usa el nombre que envía el cliente. La extensión
        // ya está validada contra la lista blanca del tipo de archivo.
        $name = Str::random(40).'.'.strtolower($upload->getClientOriginalExtension());
        $path = $upload->storeAs("pieces/{$piece->uuid}", $name, ['disk' => $disk]);

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar el archivo en el disco '.$disk.'.');
        }

        try {
            $file = new PieceFile([
                'file_type' => $type->value,
                'label' => $label,
                'disk' => $disk,
                'file_path' => $path,
                // MIME detectado por el contenido, no el declarado por el cliente.
                'mime_type' => $upload->getMimeType() ?? 'application/octet-stream',
                'file_size_bytes' => (int) $upload->getSize(),
                'is_public' => $isPublic,
            ]);
            $file->piece_id = $piece->id;
            $file->uploaded_by = $user->id;

            $piece = DB::transaction(function () use ($user, $piece, $file): Piece {
                $locked = $this->lockPiece->execute($user, $piece, 'uploadFile');
                $this->ensureWithinQuota($locked, $user, $file->file_size_bytes);
                $file->save();

                return $locked;
            });
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }

        return $file->setRelation('piece', $piece);
    }

    /**
     * Topes de almacenamiento: archivos por pieza y megabytes por usuario.
     *
     * Se comprueba con la pieza bloqueada y la fila del usuario bloqueada, así dos
     * subidas simultáneas (a la misma pieza o a piezas distintas del mismo usuario)
     * no pueden pasar a la vez el mismo hueco de cuota.
     */
    private function ensureWithinQuota(Piece $piece, User $user, int $bytes): void
    {
        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $maxFiles = max(1, (int) config('biblioteca.files.max_per_piece'));
        if (PieceFile::query()->where('piece_id', $piece->id)->count() >= $maxFiles) {
            throw ValidationException::withMessages([
                'file' => "La pieza ya tiene el máximo de {$maxFiles} archivos.",
            ]);
        }

        $quotaMb = max(1, (int) config('biblioteca.files.quota_mb_per_user'));
        $used = (int) PieceFile::query()->where('uploaded_by', $user->id)->sum('file_size_bytes');
        if ($used + $bytes > $quotaMb * 1024 * 1024) {
            throw ValidationException::withMessages([
                'file' => "El archivo supera tu cuota de almacenamiento de {$quotaMb} MB.",
            ]);
        }
    }
}
