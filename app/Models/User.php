<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * rol_id no se incluye a propósito: asignarlo en masa permitiría a un usuario
     * darse el rol de administrador desde un formulario. Asígnalo explícitamente
     * (p. ej. $user->rol()->associate($rol)) solo desde acciones autorizadas.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Rol asignado al usuario.
     */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    /**
     * Indica si el usuario tiene alguno de los roles indicados.
     */
    public function tieneRol(string ...$roles): bool
    {
        return $this->rol !== null && in_array($this->rol->nombre, $roles, true);
    }

    /**
     * Indica si el usuario tiene el permiso indicado a través de su rol.
     */
    public function tienePermiso(string $permiso): bool
    {
        return $this->rol?->tienePermiso($permiso) ?? false;
    }

    public function esAdministrador(): bool
    {
        return $this->tieneRol(Rol::ADMINISTRADOR);
    }

    public function esMaestro(): bool
    {
        return $this->tieneRol(Rol::MAESTRO);
    }
}
