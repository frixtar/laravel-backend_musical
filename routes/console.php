<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Purga los tokens de Sanctum caducados hace más de 24 horas.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Purga las filas caducadas de la caché en base de datos (listados de catálogo).
Schedule::command('catalog:prune-cache')->hourly();
