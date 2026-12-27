<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\Genre;

final class CreateGenreAction
{
    public function execute(string $name, string $slug, ?int $parentId): Genre
    {
        return Genre::create([
            'name' => $name,
            'slug' => $slug,
            'parent_id' => $parentId,
        ]);
    }
}
