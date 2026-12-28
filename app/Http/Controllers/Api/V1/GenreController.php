<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CreateGenreAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogIndexRequest;
use App\Http\Requests\Catalog\StoreGenreRequest;
use App\Http\Resources\GenreResource;
use App\Models\Genre;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GenreController extends Controller
{
    /**
     * Listado cacheado (CatalogCache); se invalida al crear/modificar un registro.
     */
    public function index(CatalogIndexRequest $request, CatalogCache $cache): AnonymousResourceCollection
    {
        $genres = $cache->remember('genres', $request->cacheParams(), fn () => Genre::query()
            ->with('parent')
            ->when($request->searchPattern(), fn ($query, string $pattern) => $query->where('name', 'ilike', $pattern))
            ->orderBy('name')
            ->paginate($request->perPage()));

        // Ruta del paginador rehecha por petición (ver TagController::index).
        return GenreResource::collection($genres->withPath($request->url())->withQueryString());
    }

    public function store(StoreGenreRequest $request, CreateGenreAction $action): JsonResponse
    {
        $genre = $action->execute(
            name: $request->string('name')->toString(),
            slug: $request->string('slug')->toString(),
            parentId: $request->filled('parent_id') ? $request->integer('parent_id') : null,
        );

        return (new GenreResource($genre->load('parent')))->response()->setStatusCode(201);
    }
}
