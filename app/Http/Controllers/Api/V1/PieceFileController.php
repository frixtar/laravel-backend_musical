<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Pieces\CreatePieceFileDownloadUrlAction;
use App\Actions\Pieces\UploadPieceFileAction;
use App\Enums\PieceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pieces\StorePieceFileRequest;
use App\Http\Resources\PieceFileResource;
use App\Models\Piece;
use App\Models\PieceFile;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PieceFileController extends Controller
{
    /**
     * Autorización (PiecePolicy::uploadFile) en StorePieceFileRequest::authorize().
     */
    public function store(StorePieceFileRequest $request, Piece $piece, UploadPieceFileAction $action): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        $file = $action->execute(
            piece: $piece,
            user: $user,
            upload: $request->uploadedFile(),
            type: $request->fileType(),
            label: $request->string('label')->toString(),
            isPublic: $request->isPublic(),
        );

        return (new PieceFileResource($file))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Devuelve una URL de descarga de vida corta. Acceso:
     *   - Archivo público de una pieza publicada: sin autenticación.
     *   - Cualquier otro caso: token válido de una cuenta activa que pueda ver la pieza.
     *
     * @throws AuthenticationException
     */
    public function download(Piece $piece, PieceFile $file, CreatePieceFileDownloadUrlAction $action): JsonResponse
    {
        $publicAccess = $file->is_public && $piece->status === PieceStatus::Published;

        if (! $publicAccess) {
            $user = $this->optionalActiveUser();

            if ($user === null) {
                throw new AuthenticationException;
            }

            Gate::forUser($user)->authorize('view', $piece);
        }

        $link = $action->execute($file->setRelation('piece', $piece));

        return response()->json([
            'data' => [
                'url' => $link['url'],
                'expires_at' => $link['expires_at']->toIso8601String(),
            ],
        ]);
    }

    /**
     * Descarga controlada en disco local. Solo accesible con la URL firmada que
     * genera download() (middleware "signed"); caduca según biblioteca.files.
     */
    public function stream(PieceFile $file): StreamedResponse
    {
        $disk = Storage::disk($file->disk);

        abort_unless($disk->exists($file->file_path), Response::HTTP_NOT_FOUND);

        return $disk->download($file->file_path, $file->downloadName(), [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Esta ruta no exige auth:sanctum (los archivos públicos no lo necesitan), así
     * que el token se resuelve aquí; una cuenta desactivada cuenta como anónima.
     */
    private function optionalActiveUser(): ?User
    {
        $user = Auth::guard('sanctum')->user();

        return $user instanceof User && $user->is_active ? $user : null;
    }
}
