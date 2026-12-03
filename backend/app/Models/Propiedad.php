<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Propiedad extends Model
{
    use SoftDeletes;   // al vencer (30 o 60 días) se elimina pero queda guardada

    protected $table = 'propiedades';

    protected $guarded = [];

    /**
     * Características y servicios que se pueden marcar (RF-043).
     * Se guardan las claves; el texto es el que se muestra.
     */
    public const CARACTERISTICAS = [
        'ascensor'        => 'Ascensor',
        'porteria'        => 'Portería / vigilancia 24 h',
        'piscina'         => 'Piscina',
        'gimnasio'        => 'Gimnasio',
        'zona_bbq'        => 'Zona BBQ',
        'salon_comunal'   => 'Salón comunal',
        'parque_infantil' => 'Parque infantil',
        'balcon'          => 'Balcón',
        'terraza'         => 'Terraza',
        'jardin'          => 'Jardín o patio',
        'chimenea'        => 'Chimenea',
        'deposito'        => 'Depósito',
        'amoblado'        => 'Amoblado',
        'mascotas'        => 'Acepta mascotas',
        'gas_natural'     => 'Gas natural',
        'internet'        => 'Internet / fibra óptica',
    ];

    /** Máximo de fotos adicionales (además de la principal). */
    public const MAX_FOTOS = 9;

    protected $casts = [
        'verificada'      => 'boolean',
        'precio'          => 'integer',
        'lat'             => 'float',
        'lng'             => 'float',
        'caracteristicas' => 'array',
        'imagen_meta'     => 'array',
    ];

    /**
     * Lo que un visitante puede ver y contactar hoy: publicada, no vencida y de una cuenta activa.
     * Es la misma regla del listado público; la usan también los contactos y las visitas.
     */
    public function scopeDisponibleAlPublico($q)
    {
        return $q->where('propiedades.estado', 'publicada')
            ->where(fn ($v) => $v->whereNull('propiedades.publicada_hasta')
                ->orWhere('propiedades.publicada_hasta', '>', \Illuminate\Support\Carbon::now()->toDateTimeString()))
            ->whereHas('vendedor', fn ($u) => $u->where('estado', 'activo'));
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Agente de la inmobiliaria asignado a esta propiedad. */
    public function agente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agente_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function visitas(): HasMany
    {
        return $this->hasMany(Visita::class);
    }

    /** Fotos adicionales, en el orden en que se subieron. */
    public function fotos(): HasMany
    {
        return $this->hasMany(PropiedadFoto::class)->orderBy('orden')->orderBy('id');
    }

    /** Publicaciones (anuncios) de esta propiedad. */
    public function publicaciones(): HasMany
    {
        return $this->hasMany(Publicacion::class);
    }
}
