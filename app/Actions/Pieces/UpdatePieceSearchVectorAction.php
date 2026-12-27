<?php

declare(strict_types=1);

namespace App\Actions\Pieces;

use App\Models\Piece;
use Illuminate\Support\Facades\DB;

/**
 * Recalcula pieces.search_vector en una sola sentencia SQL, con pesos:
 *   A: title, catalog_number
 *   B: subtitle, full_name de los compositores
 *   C: nombres de etiquetas e instrumentos
 * El texto pasa por unaccent() para que las búsquedas ignoren tildes.
 *
 * No modifica updated_at: el índice no es un cambio de contenido.
 */
final class UpdatePieceSearchVectorAction
{
    private const SQL = <<<'SQL'
        UPDATE pieces AS p
        SET search_vector =
            setweight(to_tsvector(?::regconfig, unaccent(concat_ws(' ', p.title, p.catalog_number))), 'A')
            || setweight(to_tsvector(?::regconfig, unaccent(concat_ws(' ',
                p.subtitle,
                (SELECT string_agg(DISTINCT c.full_name, ' ')
                   FROM composer_piece AS cp
                   JOIN composers AS c ON c.id = cp.composer_id
                  WHERE cp.piece_id = p.id)
            ))), 'B')
            || setweight(to_tsvector(?::regconfig, unaccent(concat_ws(' ',
                (SELECT string_agg(t.name, ' ')
                   FROM piece_tag AS pt
                   JOIN tags AS t ON t.id = pt.tag_id
                  WHERE pt.piece_id = p.id),
                (SELECT string_agg(i.name, ' ')
                   FROM instrument_piece AS ip
                   JOIN instruments AS i ON i.id = ip.instrument_id
                  WHERE ip.piece_id = p.id)
            ))), 'C')
        WHERE p.id IN (%s)
        SQL;

    public function execute(Piece $piece): void
    {
        $this->forIds([$piece->id]);
    }

    /**
     * @param  list<int>  $ids
     * @return int filas actualizadas
     */
    public function forIds(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $config = self::textSearchConfig();
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        return DB::update(
            sprintf(self::SQL, $placeholders),
            [$config, $config, $config, ...array_map('intval', $ids)],
        );
    }

    /**
     * Configuración de text search de PostgreSQL (se pasa como parámetro, nunca interpolada).
     */
    public static function textSearchConfig(): string
    {
        return (string) config('biblioteca.search.text_config');
    }
}
