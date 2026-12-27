<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $piece_id
 * @property string $file_type
 * @property string $label
 * @property string $disk
 * @property string $file_path
 * @property string $mime_type
 * @property int $file_size_bytes
 * @property bool $is_public
 * @property int $uploaded_by
 */
class PieceFile extends Model
{
    protected $table = 'piece_files';

    /**
     * piece_id y uploaded_by los fija la Action de subida, no el cliente.
     *
     * @var list<string>
     */
    protected $fillable = [
        'file_type',
        'label',
        'disk',
        'file_path',
        'mime_type',
        'file_size_bytes',
        'is_public',
    ];

    /**
     * Valores por defecto alineados con el changelog (disk 's3', is_public true).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'disk' => 's3',
        'is_public' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'file_size_bytes' => 'integer',
        ];
    }

    /**
     * Nombre de descarga legible a partir de la etiqueta y la extensión guardada.
     */
    public function downloadName(): string
    {
        $base = Str::slug($this->label) ?: 'archivo';
        $extension = pathinfo($this->file_path, PATHINFO_EXTENSION);

        return $extension === '' ? $base : $base.'.'.$extension;
    }

    /**
     * @return BelongsTo<Piece, $this>
     */
    public function piece(): BelongsTo
    {
        return $this->belongsTo(Piece::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
