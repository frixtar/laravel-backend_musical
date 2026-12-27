<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CreateTagAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogIndexRequest;
use App\Http\Requests\Catalog\StoreTagRequest;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TagController extends Controller
{
    /**
     * Listado cacheado (CatalogCache); se invalida al crear/modificar un registro.
     */
    public function index(CatalogIndexRequest $request, CatalogCache $cache): AnonymousResourceCollection
    {
        $tags = $cache->remember('tags', $request->cacheParams(), fn () => Tag::query()
            ->when($request->searchPattern(), fn ($query, string $pattern) => $query->where('name', 'ilike', $pattern))
            ->orderBy('name')
            ->paginate($request->perPage()));

        return TagResource::collection($tags->withQueryString());
    }

    public function store(StoreTagRequest $request, CreateTagAction $action): JsonResponse
    {
        $tag = $action->execute(
            name: $request->string('name')->toString(),
            slug: $request->string('slug')->toString(),
        );

        return (new TagResource($tag))->response()->setStatusCode(201);
    }
}
