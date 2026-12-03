<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paquete de publicaciones que el administrador ofrece a vendedores e inmobiliarias:
 * "cantidad" propiedades, cada una publicada durante "dias" días, por un precio fijo (COP).
 * El de cantidad 1 es la publicación individual.
 */
class PaquetePublicacion extends Model
{
    protected $table = 'paquetes_publicacion';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cantidad' => 'integer', 'dias' => 'integer', 'precio' => 'integer', 'activo' => 'boolean', 'orden' => 'integer'];
    }
}
