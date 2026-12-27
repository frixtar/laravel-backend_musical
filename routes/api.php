<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ComposerController;
use App\Http\Controllers\Api\V1\GenreController;
use App\Http\Controllers\Api\V1\InstrumentController;
use App\Http\Controllers\Api\V1\PieceController;
use App\Http\Controllers\Api\V1\PieceFileController;
use App\Http\Controllers\Api\V1\PieceModerationController;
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

        // Flujo editorial: requiere piece:approve (PiecePolicy::approve / ::archive).
        Route::patch('pieces/{piece}/approve', [PieceModerationController::class, 'approve'])
            ->middleware('can:approve,piece')
            ->name('pieces.approve');
        Route::patch('pieces/{piece}/archive', [PieceModerationController::class, 'archive'])
            ->middleware('can:archive,piece')
            ->name('pieces.archive');

        Route::post('pieces/{piece}/files', [PieceFileController::class, 'store'])->name('pieces.files.store');

        // Administración de usuarios.
        Route::prefix('admin')->name('admin.')->middleware('can:user:manage')->group(function (): void {
            Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
            Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
            Route::patch('users/{user}/status', [AdminUserController::class, 'updateStatus'])->name('users.status');
            Route::put('users/{user}/roles', [AdminUserController::class, 'updateRoles'])->name('users.roles');
        });
    });

    // Descarga: pública para archivos públicos de piezas publicadas; en otro caso
    // el controlador exige un token Sanctum válido de una cuenta activa.
    Route::get('pieces/{piece}/files/{file}/download', [PieceFileController::class, 'download'])
        ->scopeBindings()
        ->middleware('throttle:60,1')
        ->name('pieces.files.download');

    // Entrega controlada para discos locales, solo con URL firmada y vigente.
    Route::get('files/{file}/stream', [PieceFileController::class, 'stream'])
        ->middleware(['signed', 'throttle:60,1'])
        ->name('files.stream');
});
