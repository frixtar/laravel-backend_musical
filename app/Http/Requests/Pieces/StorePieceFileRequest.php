<?php

declare(strict_types=1);

namespace App\Http\Requests\Pieces;

use App\Enums\PieceFileType;
use App\Models\Piece;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class StorePieceFileRequest extends FormRequest
{
    /**
     * PiecePolicy::uploadFile antes de validar (y de procesar el archivo): sin permiso, 403.
     */
    public function authorize(): bool
    {
        $piece = $this->route('piece');

        return $piece instanceof Piece && ($this->user()?->can('uploadFile', $piece) ?? false);
    }

    /**
     * La extensión permitida y el MIME real dependen de file_type.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fileRules = ['required', 'file', 'max:'.(int) config('biblioteca.files.max_size_kb')];
        $type = PieceFileType::tryFrom((string) $this->input('file_type'));

        if ($type !== null) {
            $fileRules[] = 'extensions:'.implode(',', $type->extensions());
            $fileRules[] = 'mimetypes:'.implode(',', $type->mimeTypes());
        }

        return [
            'file' => $fileRules,
            'file_type' => ['required', Rule::enum(PieceFileType::class)],
            'label' => ['required', 'string', 'max:150'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    public function uploadedFile(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return $file;
    }

    public function fileType(): PieceFileType
    {
        return PieceFileType::from($this->string('file_type')->toString());
    }

    public function isPublic(): bool
    {
        // Mismo valor por defecto que la columna piece_files.is_public.
        return $this->boolean('is_public', true);
    }
}
