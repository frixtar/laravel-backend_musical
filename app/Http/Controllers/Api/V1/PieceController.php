<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Pieces\CreatePieceAction;
use App\Actions\Pieces\DeletePieceAction;
use App\Actions\Pieces\SearchPiecesAction;
use App\Actions\Pieces\UpdatePieceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pieces\IndexPieceRequest;
use App\Http\Requests\Pieces\StorePieceRequest;
use App\Http\Requests\Pieces\UpdatePieceRequest;
use App\Http\Resources\PieceResource;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PieceController extends Controller
{
    /**
     * Relaciones del detalle.
     */
    public const DETAIL_RELATIONS = ['genre.parent', 'composers', 'instruments', 'tags', 'files', 'creator', 'approver'];

    /**
     * Buscador: texto completo + trigramas y filtros facetados (SearchPiecesAction).
     */
    public function index(IndexPieceRequest $request, SearchPiecesAction $action): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Piece::class);

        $pieces = $action->execute($this->user($request), $request->toCriteria())->withQueryString();

        return PieceResource::collection($pieces);
    }

    public function show(Piece $piece): PieceResource
    {
        Gate::authorize('view', $piece);

        return new PieceResource($piece->load(self::DETAIL_RELATIONS));
    }

    /**
     * Autorización (PiecePolicy::create) en StorePieceRequest::authorize().
     */
    public function store(StorePieceRequest $request, CreatePieceAction $action): JsonResponse
    {
        $piece = $action->execute($this->user($request), $request->toPieceData());

        return (new PieceResource($piece->load(self::DETAIL_RELATIONS)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Autorización (PiecePolicy::update) en UpdatePieceRequest::authorize().
     */
    public function update(UpdatePieceRequest $request, Piece $piece, UpdatePieceAction $action): PieceResource
    {
        $piece = $action->execute($this->user($request), $piece, $request->toPieceData());

        return new PieceResource($piece->load(self::DETAIL_RELATIONS));
    }

    public function destroy(Request $request, Piece $piece, DeletePieceAction $action): Response
    {
        Gate::authorize('delete', $piece);

        $action->execute($this->user($request), $piece);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
