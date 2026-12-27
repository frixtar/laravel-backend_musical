<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Piece;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use stdClass;

/**
 * Las relaciones solo se serializan si el controlador las cargó con with()/load(),
 * así el Resource nunca dispara consultas por sí mismo (sin N+1).
 *
 * @mixin Piece
 */
class PieceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'catalog_number' => $this->catalog_number,
            'composition_year' => $this->composition_year,
            'musical_key' => $this->musical_key,
            'duration_seconds' => $this->duration_seconds,
            'difficulty_level' => $this->difficulty_level,
            'status' => $this->status->value,
            // Objeto vacío ({}) en lugar de lista vacía ([]) para que el cliente reciba siempre un objeto.
            'metadata' => $this->metadata === [] ? new stdClass : $this->metadata,
            'genre' => new GenreResource($this->whenLoaded('genre')),
            'composers' => ComposerResource::collection($this->whenLoaded('composers')),
            'instruments' => InstrumentResource::collection($this->whenLoaded('instruments')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'files' => PieceFileResource::collection($this->whenLoaded('files')),
            'files_count' => $this->whenCounted('files'),
            'created_by' => $this->whenLoaded('creator', fn (): array => $this->userSummary($this->creator)),
            'approved_by' => $this->whenLoaded('approver', fn (): ?array => $this->userSummary($this->approver)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'abilities' => $this->abilities($request),
        ];
    }

    /**
     * Qué puede hacer el usuario actual con esta pieza, para que el frontend
     * muestre u oculte acciones. La autorización real sigue en el backend.
     *
     * @return array{update: bool, delete: bool, upload_files: bool, approve: bool}|null
     */
    private function abilities(Request $request): ?array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        $gate = Gate::forUser($user);

        return [
            'update' => $gate->allows('update', $this->resource),
            'delete' => $gate->allows('delete', $this->resource),
            'upload_files' => $gate->allows('uploadFile', $this->resource),
            'approve' => $gate->allows('approve', $this->resource),
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function userSummary(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'name' => $user->name];
    }
}
