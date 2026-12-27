<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CreateComposerAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogIndexRequest;
use App\Http\Requests\Catalog\StoreComposerRequest;
use App\Http\Resources\ComposerResource;
use App\Models\Composer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ComposerController extends Controller
{
    public function index(CatalogIndexRequest $request): AnonymousResourceCollection
    {
        // ILIKE '%…%' sobre full_name aprovecha el índice trigram idx_composers_name_trgm.
        $composers = Composer::query()
            ->when($request->searchPattern(), fn ($query, string $pattern) => $query->where('full_name', 'ilike', $pattern))
            ->orderBy('full_name')
            ->paginate($request->perPage())
            ->withQueryString();

        return ComposerResource::collection($composers);
    }

    public function store(StoreComposerRequest $request, CreateComposerAction $action): JsonResponse
    {
        /** @var array{full_name: string, birth_year?: int|null, death_year?: int|null, nationality?: string|null, era?: string|null, bio?: string|null} $data */
        $data = $request->validated();

        return (new ComposerResource($action->execute($data)))->response()->setStatusCode(201);
    }
}
