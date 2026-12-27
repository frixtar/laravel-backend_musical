<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Enums\PermissionName;
use App\Enums\PieceStatus;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Buscador de piezas sobre PostgreSQL:
 *   - Texto completo: search_vector @@ plainto_tsquery(config, unaccent(q)).
 *   - Respaldo por trigramas: similarity(unaccent(title), unaccent(q)) > umbral,
 *     para errores tipográficos y palabras parciales del título.
 *   - Relevancia: ts_rank + similarity, de mayor a menor.
 *   - Filtros facetados combinables (AND).
 * Sin piece:approve solo se devuelven piezas publicadas.
 */
final class SearchPiecesAction
{
    /**
     * Relaciones del listado (una consulta por relación, no por pieza).
     */
    public const LIST_RELATIONS = ['genre', 'composers', 'instruments', 'tags', 'creator'];

    /**
     * @return LengthAwarePaginator<int, Piece>
     */
    public function execute(User $user, PieceSearchCriteria $criteria): LengthAwarePaginator
    {
        $query = Piece::query()->select('pieces.*');

        $this->applyStatus($query, $user, $criteria->status);
        $this->applyFacets($query, $criteria);

        if ($criteria->q !== null) {
            $this->applyTextSearch($query, $criteria->q);
        } else {
            $query->orderByDesc('pieces.created_at');
        }

        return $query
            ->orderByDesc('pieces.id')
            ->with(self::LIST_RELATIONS)
            ->withCount('files')
            ->paginate($criteria->perPage);
    }

    /**
     * @param  Builder<Piece>  $query
     */
    private function applyStatus(Builder $query, User $user, ?PieceStatus $status): void
    {
        if (! $user->checkPermissionTo(PermissionName::PieceApprove->value)) {
            $query->where('pieces.status', PieceStatus::Published->value);

            return;
        }

        if ($status !== null) {
            $query->where('pieces.status', $status->value);
        }
    }

    /**
     * @param  Builder<Piece>  $query
     */
    private function applyFacets(Builder $query, PieceSearchCriteria $criteria): void
    {
        $query
            ->when($criteria->genreId, fn (Builder $q, int $id) => $q->where('pieces.genre_id', $id))
            ->when($criteria->difficultyLevel, fn (Builder $q, string $level) => $q->where('pieces.difficulty_level', $level))
            ->when($criteria->musicalKey, fn (Builder $q, string $key) => $q->where('pieces.musical_key', $key))
            ->when($criteria->yearFrom, fn (Builder $q, int $year) => $q->where('pieces.composition_year', '>=', $year))
            ->when($criteria->yearTo, fn (Builder $q, int $year) => $q->where('pieces.composition_year', '<=', $year))
            ->when($criteria->composerId, fn (Builder $q, int $id) => $this->wherePivot($q, 'composer_piece', 'composer_id', $id))
            ->when($criteria->instrumentId, fn (Builder $q, int $id) => $this->wherePivot($q, 'instrument_piece', 'instrument_id', $id))
            ->when($criteria->tagId, fn (Builder $q, int $id) => $this->wherePivot($q, 'piece_tag', 'tag_id', $id))
            ->when($criteria->fileType, fn (Builder $q, $type) => $q->whereExists(
                fn (QueryBuilder $files) => $files->selectRaw('1')
                    ->from('piece_files')
                    ->whereColumn('piece_files.piece_id', 'pieces.id')
                    ->where('piece_files.file_type', $type->value),
            ));
    }

    /**
     * EXISTS sobre la tabla pivote: evita el JOIN con la tabla del catálogo que haría whereHas().
     *
     * @param  Builder<Piece>  $query
     * @return Builder<Piece>
     */
    private function wherePivot(Builder $query, string $table, string $column, int $id): Builder
    {
        return $query->whereExists(
            fn (QueryBuilder $pivot) => $pivot->selectRaw('1')
                ->from($table)
                ->whereColumn("{$table}.piece_id", 'pieces.id')
                ->where("{$table}.{$column}", $id),
        );
    }

    /**
     * @param  Builder<Piece>  $query
     */
    private function applyTextSearch(Builder $query, string $term): void
    {
        $config = UpdatePieceSearchVectorAction::textSearchConfig();
        $threshold = (float) config('biblioteca.search.trigram_threshold');
        $tsQuery = 'plainto_tsquery(?::regconfig, unaccent(?))';
        $similarity = 'similarity(unaccent(pieces.title), unaccent(?))';

        $query
            ->where(function (Builder $match) use ($tsQuery, $similarity, $config, $term, $threshold): void {
                $match->whereRaw("pieces.search_vector @@ {$tsQuery}", [$config, $term])
                    ->orWhereRaw("{$similarity} > ?", [$term, $threshold]);
            })
            ->selectRaw(
                "(ts_rank(coalesce(pieces.search_vector, ''::tsvector), {$tsQuery}) + {$similarity}) AS relevance",
                [$config, $term, $term],
            )
            ->orderByDesc('relevance');
    }
}
