<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role_id', 'inmobiliaria_id', 'telefono', 'tipo_documento', 'numero_documento', 'representante_legal', 'pais_residencia', 'estado', 'avatar', 'publicaciones_gratis', 'correo_respaldo'])]
#[Hidden(['password', 'remember_token', 'correo_respaldo'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Estados posibles de una cuenta dentro del panel de administración. */
    public const ESTADOS = ['activo', 'inactivo', 'pendiente'];

    /** Roles que aparecen en el formulario del panel (soporte e invitado son internos del sistema). */
    public const ROLES_PANEL = ['administrador', 'vendedor', 'inmobiliaria', 'agente'];

    /** Cuenta nueva: copia el número de publicaciones gratis vigente (cambiarlo después no toca las existentes). */
    protected static function booted(): void
    {
        static::creating(function (User $usuario) {
            if (! array_key_exists('publicaciones_gratis', $usuario->getAttributes())) {
                try {
                    $usuario->publicaciones_gratis = \App\Services\Publicaciones\LimiteGratisService::valorNuevas();
                } catch (\Throwable $e) {
                    // si la tabla de ajustes no existe todavía, queda el valor por defecto de la base (1)
                }
            }
        });
    }

    /** Rol del usuario (administrador, vendedor, inmobiliaria, agente, soporte). */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Calificaciones y comentarios que los visitantes le dejaron a este vendedor o inmobiliaria. */
    public function calificaciones(): HasMany
    {
        return $this->hasMany(CalificacionVendedor::class, 'vendedor_id');
    }

    /** Membresías contratadas por este vendedor o inmobiliaria. */
    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class);
    }

    
    /** Inmobiliaria a la que pertenece este agente (null si no es agente). */
    public function inmobiliaria(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inmobiliaria_id');
    }

    /** Agentes dados de alta por esta inmobiliaria. */
    public function agentes(): HasMany
    {
        return $this->hasMany(User::class, 'inmobiliaria_id');
    }

    /** Historial de verificaciones de esta cuenta, la más reciente primero. */
    public function verificaciones(): HasMany
    {
        return $this->hasMany(Verificacion::class)->latest();
    }

    /** ¿Tiene alguno de estos roles? Ej: $user->tieneRol('administrador', 'soporte') */
    public function tieneRol(string ...$roles): bool
    {
        return in_array($this->role?->nombre, $roles, true);
    }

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
}