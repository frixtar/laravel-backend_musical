<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\Tag;

final class CreateTagAction
{
    public function execute(string $name, string $slug): Tag
    {
        return Tag::create(['name' => $name, 'slug' => $slug]);
    }
}
