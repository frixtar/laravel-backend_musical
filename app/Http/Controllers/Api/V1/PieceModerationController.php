<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Pieces\ApprovePieceAction;
use App\Actions\Pieces\ArchivePieceAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\PieceResource;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Flujo editorial. La autorización (PiecePolicy::approve / ::archive, permiso
 * piece:approve) la aplica el middleware "can" de cada ruta.
 */
class PieceModerationController extends Controller
{
    public function approve(Request $request, Piece $piece, ApprovePieceAction $action): PieceResource
    {
        $piece = $action->execute($piece, $this->user($request));

        return new PieceResource($piece->load(PieceController::DETAIL_RELATIONS));
    }

    public function archive(Request $request, Piece $piece, ArchivePieceAction $action): PieceResource
    {
        $piece = $action->execute($piece, $this->user($request));

        return new PieceResource($piece->load(PieceController::DETAIL_RELATIONS));
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
