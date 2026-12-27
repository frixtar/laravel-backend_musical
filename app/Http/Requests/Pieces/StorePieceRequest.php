<?php

declare(strict_types=1);

namespace App\Http\Requests\Pieces;

use App\Actions\Pieces\PieceData;
use App\Enums\PieceStatus;
use App\Models\Piece;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePieceRequest extends FormRequest
{
    private const DEFAULT_CONTRIBUTION_ROLE = 'composer';

    private const MAX_METADATA_JSON_LENGTH = 20000;

    /**
     * Máximo de elementos por relación. Fuente única para la regla max del array
     * y para omitir las reglas por elemento cuando se supera.
     */
    private const MAX_RELATION_ITEMS = ['composers' => 50, 'instruments' => 100, 'tags' => 50];

    /**
     * PiecePolicy::create, antes de validar: sin permiso responde 403, no 422.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Piece::class) ?? false;
    }

    /**
     * metadata puede llegar como objeto JSON o, en multipart, como texto JSON.
     */
    protected function prepareForValidation(): void
    {
        $metadata = $this->input('metadata');

        if (is_string($metadata)) {
            $decoded = json_decode($metadata, true);

            if (is_array($decoded)) {
                $this->merge(['metadata' => $decoded]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxYear = (int) now()->format('Y');
        $max = self::MAX_RELATION_ITEMS;

        $rules = [
            'title' => $this->titleRules(),
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'catalog_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'composition_year' => ['sometimes', 'nullable', 'integer', 'between:1,'.$maxYear],
            'musical_key' => ['sometimes', 'nullable', 'string', 'max:50'],
            'duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:2147483647'],
            'difficulty_level' => ['sometimes', 'nullable', 'string', 'max:30'],
            'status' => ['sometimes', Rule::enum(PieceStatus::class)],
            'genre_id' => ['sometimes', 'nullable', 'integer', 'exists:genres,id'],
            'metadata' => ['sometimes', 'array', $this->metadataIsObject()],

            'composers' => ['sometimes', 'array', 'max:'.$max['composers']],
            'composers.*' => ['array:id,contribution_role'],
            'composers.*.id' => ['required', 'integer', 'exists:composers,id'],
            'composers.*.contribution_role' => ['sometimes', 'string', 'max:50'],

            'instruments' => ['sometimes', 'array', 'max:'.$max['instruments']],
            'instruments.*' => ['array:id,quantity,is_solo'],
            'instruments.*.id' => ['required', 'integer', 'distinct', 'exists:instruments,id'],
            'instruments.*.quantity' => ['sometimes', 'integer', 'between:1,32767'],
            'instruments.*.is_solo' => ['sometimes', 'boolean'],

            'tags' => ['sometimes', 'array', 'max:'.$max['tags']],
            'tags.*' => ['integer', 'distinct', 'exists:tags,id'],
        ];

        // Laravel valida cada elemento aunque el array ya haya fallado su max, con
        // una consulta exists por elemento. Si el array supera su máximo se devuelve
        // solo el error del propio array, sin trabajo por elemento.
        foreach ($max as $field => $limit) {
            $items = $this->input($field);

            if (is_array($items) && count($items) > $limit) {
                foreach (array_keys($rules) as $key) {
                    if (str_starts_with($key, $field.'.')) {
                        unset($rules[$key]);
                    }
                }
            }
        }

        return $rules;
    }

    /**
     * composer_piece tiene PK (composer_id, piece_id, contribution_role): un mismo
     * compositor puede figurar con varios roles, pero no repetir el mismo par.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $seen = [];

                foreach ((array) $this->input('composers', []) as $index => $composer) {
                    if (! is_array($composer) || ! isset($composer['id'])) {
                        continue;
                    }

                    $key = $composer['id'].'|'.($composer['contribution_role'] ?? self::DEFAULT_CONTRIBUTION_ROLE);

                    if (isset($seen[$key])) {
                        $validator->errors()->add("composers.{$index}", 'El compositor ya figura con ese rol.');
                    }

                    $seen[$key] = true;
                }
            },
        ];
    }

    public function toPieceData(): PieceData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new PieceData(
            attributes: Arr::only($validated, (new Piece)->getFillable()),
            status: isset($validated['status']) ? PieceStatus::from($validated['status']) : null,
            composers: $this->composersFrom($validated),
            instruments: $this->instrumentsFrom($validated),
            tags: array_key_exists('tags', $validated)
                ? array_values(array_map('intval', $validated['tags']))
                : null,
        );
    }

    /**
     * @return list<string>
     */
    protected function titleRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<array{id: int, contribution_role: string}>|null
     */
    private function composersFrom(array $validated): ?array
    {
        if (! array_key_exists('composers', $validated)) {
            return null;
        }

        return array_values(array_map(
            static fn (array $composer): array => [
                'id' => (int) $composer['id'],
                'contribution_role' => (string) ($composer['contribution_role'] ?? self::DEFAULT_CONTRIBUTION_ROLE),
            ],
            $validated['composers'],
        ));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<int, array{quantity: int, is_solo: bool}>|null
     */
    private function instrumentsFrom(array $validated): ?array
    {
        if (! array_key_exists('instruments', $validated)) {
            return null;
        }

        $instruments = [];

        foreach ($validated['instruments'] as $instrument) {
            $instruments[(int) $instrument['id']] = [
                'quantity' => (int) ($instrument['quantity'] ?? 1),
                'is_solo' => filter_var($instrument['is_solo'] ?? false, FILTER_VALIDATE_BOOL),
            ];
        }

        return $instruments;
    }

    /**
     * metadata debe ser un objeto JSON (no una lista) y de tamaño acotado.
     */
    private function metadataIsObject(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value)) {
                return;
            }

            if ($value !== [] && array_is_list($value)) {
                $fail('El campo metadata debe ser un objeto JSON, no una lista.');

                return;
            }

            if (strlen((string) json_encode($value)) > self::MAX_METADATA_JSON_LENGTH) {
                $fail('El campo metadata es demasiado grande.');
            }
        };
    }
}
