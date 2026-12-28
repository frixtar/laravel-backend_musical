<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// La API usa tokens Bearer y no necesita sesión: sin StartSession (ni los
// middlewares que leen la sesión), una visita anónima a la portada no escribe
// una fila en la tabla sessions.
Route::get('/', function () {
    return view('welcome');
})->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class]);
