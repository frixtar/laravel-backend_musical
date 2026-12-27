<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PieceFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * No expone disk ni file_path: el cliente siempre descarga a través de download_url.
 *
 * @mixin PieceFile
 */
class PieceFileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file_type' => $this->file_type,
            'label' => $this->label,
            'mime_type' => $this->mime_type,
            'file_size_bytes' => $this->file_size_bytes,
            'is_public' => $this->is_public,
            'created_at' => $this->created_at?->toIso8601String(),
            'download_url' => route('api.v1.pieces.files.download', [
                'piece' => $this->piece->uuid,
                'file' => $this->id,
            ]),
        ];
    }
}
