<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CreateInstrumentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogIndexRequest;
use App\Http\Requests\Catalog\StoreInstrumentRequest;
use App\Http\Resources\InstrumentResource;
use App\Models\Instrument;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InstrumentController extends Controller
{
    /**
     * Listado cacheado (CatalogCache); se invalida al crear/modificar un registro.
     */
    public function index(CatalogIndexRequest $request, CatalogCache $cache): AnonymousResourceCollection
    {
        $instruments = $cache->remember('instruments', $request->cacheParams(), fn () => Instrument::query()
            ->when($request->searchPattern(), fn ($query, string $pattern) => $query->where('name', 'ilike', $pattern))
            ->orderBy('name')
            ->paginate($request->perPage()));

        // Ruta del paginador rehecha por petición (ver TagController::index).
        return InstrumentResource::collection($instruments->withPath($request->url())->withQueryString());
    }

    public function store(StoreInstrumentRequest $request, CreateInstrumentAction $action): JsonResponse
    {
        $instrument = $action->execute(
            name: $request->string('name')->toString(),
            family: $request->filled('family') ? $request->string('family')->toString() : null,
        );

        return (new InstrumentResource($instrument))->response()->setStatusCode(201);
    }
}
