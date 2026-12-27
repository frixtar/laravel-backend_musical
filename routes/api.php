<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ComposerController;
use App\Http\Controllers\Api\V1\GenreController;
use App\Http\Controllers\Api\V1\InstrumentController;
use App\Http\Controllers\Api\V1\PieceController;
use App\Http\Controllers\Api\V1\TagController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::middleware('throttle:auth')->group(function (): void {
            Route::post('register', [AuthController::class, 'register'])->name('register');
            Route::post('login', [AuthController::class, 'login'])->name('login');
        });

        Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('me', [AuthController::class, 'me'])->name('me');
        });
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        // Catálogos: lectura con piece:view, alta rápida con piece:create.
        $catalogs = [
            'genres' => GenreController::class,
            'composers' => ComposerController::class,
            'instruments' => InstrumentController::class,
            'tags' => TagController::class,
        ];

        foreach ($catalogs as $uri => $controller) {
            Route::get($uri, [$controller, 'index'])->middleware('can:piece:view')->name($uri.'.index');
            Route::post($uri, [$controller, 'store'])->middleware('can:piece:create')->name($uri.'.store');
        }

        // Piezas: la autorización fina (propiedad, estado) la resuelve PiecePolicy.
        Route::apiResource('pieces', PieceController::class);
    });
});
