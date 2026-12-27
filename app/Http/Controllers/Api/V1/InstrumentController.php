<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CreateInstrumentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogIndexRequest;
use App\Http\Requests\Catalog\StoreInstrumentRequest;
use App\Http\Resources\InstrumentResource;
use App\Models\Instrument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InstrumentController extends Controller
{
    public function index(CatalogIndexRequest $request): AnonymousResourceCollection
    {
        $instruments = Instrument::query()
            ->when($request->searchPattern(), fn ($query, string $pattern) => $query->where('name', 'ilike', $pattern))
            ->orderBy('name')
            ->paginate($request->perPage())
            ->withQueryString();

        return InstrumentResource::collection($instruments);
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
