<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Models\Instrument;

final class CreateInstrumentAction
{
    public function execute(string $name, ?string $family): Instrument
    {
        return Instrument::create(['name' => $name, 'family' => $family]);
    }
}
