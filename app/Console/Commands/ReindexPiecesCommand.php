<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Pieces\UpdatePieceSearchVectorAction;
use App\Models\Piece;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Reconstruye pieces.search_vector de todas las piezas (incluidas las borradas
 * lógicamente, para que estén al día si se restauran), por bloques de ids.
 */
class ReindexPiecesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'pieces:reindex
                            {--chunk=500 : Piezas por sentencia UPDATE}';

    /**
     * @var string
     */
    protected $description = 'Recalcula el vector de búsqueda (search_vector) de todas las piezas';

    public function handle(UpdatePieceSearchVectorAction $action): int
    {
        $chunk = (int) $this->option('chunk');

        if ($chunk < 1 || $chunk > 10000) {
            $this->error('--chunk debe estar entre 1 y 10000.');

            return self::INVALID;
        }

        $total = Piece::withTrashed()->count();

        if ($total === 0) {
            $this->info('No hay piezas que reindexar.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $updated = 0;

        Piece::withTrashed()
            ->select('id')
            ->chunkById($chunk, function (Collection $pieces) use ($action, $bar, &$updated): void {
                /** @var list<int> $ids */
                $ids = $pieces->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
                $updated += $action->forIds($ids);
                $bar->advance(count($ids));
            });

        $bar->finish();
        $this->newLine();
        $this->info("Piezas reindexadas: {$updated}.");

        return self::SUCCESS;
    }
}
