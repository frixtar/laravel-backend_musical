<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Pieces\CreatePieceAction;
use App\Actions\Pieces\DeletePieceAction;
use App\Actions\Pieces\UpdatePieceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pieces\IndexPieceRequest;
use App\Http\Requests\Pieces\StorePieceRequest;
use App\Http\Requests\Pieces\UpdatePieceRequest;
use App\Http\Resources\PieceResource;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PieceController extends Controller
{
    /**
     * Relaciones del listado (una consulta por relación, no por pieza).
     */
    private const LIST_RELATIONS = ['genre', 'composers', 'instruments', 'tags', 'creator'];

    /**
     * Relaciones del detalle.
     */
    private const DETAIL_RELATIONS = ['genre.parent', 'composers', 'instruments', 'tags', 'files', 'creator', 'approver'];

    public function index(IndexPieceRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Piece::class);

        $pieces = Piece::query()
            ->visibleTo($this->user($request))
            ->with(self::LIST_RELATIONS)
            ->withCount('files')
            ->when($request->searchPattern(), fn (Builder $query, string $pattern) => $query->where('title', 'ilike', $pattern))
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('genre_id'), fn (Builder $query) => $query->where('genre_id', $request->integer('genre_id')))
            ->when($request->filled('composer_id'), fn (Builder $query) => $query->whereHas(
                'composers',
                fn (Builder $composers) => $composers->whereKey($request->integer('composer_id')),
            ))
            ->when($request->filled('instrument_id'), fn (Builder $query) => $query->whereHas(
                'instruments',
                fn (Builder $instruments) => $instruments->whereKey($request->integer('instrument_id')),
            ))
            ->when($request->filled('tag_id'), fn (Builder $query) => $query->whereHas(
                'tags',
                fn (Builder $tags) => $tags->whereKey($request->integer('tag_id')),
            ))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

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

    public function destroy(Piece $piece, DeletePieceAction $action): Response
    {
        Gate::authorize('delete', $piece);

        $action->execute($piece);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
