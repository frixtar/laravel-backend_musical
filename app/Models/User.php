<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_active
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * is_active no es asignable en masa: solo un administrador puede activar
     * o desactivar cuentas, de forma explícita.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Valores por defecto alineados con el changelog (is_active DEFAULT true).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Piezas creadas por el usuario (pieces.created_by).
     *
     * @return HasMany<Piece, $this>
     */
    public function createdPieces(): HasMany
    {
        return $this->hasMany(Piece::class, 'created_by');
    }

    /**
     * Piezas aprobadas por el usuario (pieces.approved_by).
     *
     * @return HasMany<Piece, $this>
     */
    public function approvedPieces(): HasMany
    {
        return $this->hasMany(Piece::class, 'approved_by');
    }

    /**
     * Archivos subidos por el usuario (piece_files.uploaded_by).
     *
     * @return HasMany<PieceFile, $this>
     */
    public function uploadedFiles(): HasMany
    {
        return $this->hasMany(PieceFile::class, 'uploaded_by');
    }
}
