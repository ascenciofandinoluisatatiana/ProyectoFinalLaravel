<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que compró una cuenta: copia del paquete y cuántas publicaciones ya gastó ("usadas"). */
class CompraPaquete extends Model
{
    protected $table = 'compras_paquete';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cantidad' => 'integer', 'dias' => 'integer', 'precio' => 'integer', 'usadas' => 'integer'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function restantes(): int
    {
        return max(0, $this->cantidad - $this->usadas);
    }
}
