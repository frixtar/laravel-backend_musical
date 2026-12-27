<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\Composer;

final class CreateComposerAction
{
    /**
     * @param  array{full_name: string, birth_year?: int|null, death_year?: int|null, nationality?: string|null, era?: string|null, bio?: string|null}  $data
     */
    public function execute(array $data): Composer
    {
        return Composer::create($data);
    }
}
