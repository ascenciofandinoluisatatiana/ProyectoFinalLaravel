<?php

namespace App\Services\Publicaciones;

use App\Models\CompraPaquete;
use App\Models\Propiedad;
use App\Models\User;
use App\Services\Paneles\AvisosGuardados;
use Illuminate\Support\Facades\DB;

/**
 * Cuánto puede publicar una cuenta (vendedor o inmobiliaria):
 *  - Gratis: las que indique users.publicaciones_gratis (1 por defecto). Cada una dura 30 días y luego se elimina.
 *    Una publicación gratis ya usada no se recupera aunque la propiedad venza o se borre (users.gratis_usadas).
 *  - De paquete: cada propiedad que se publica gasta 1 de las publicaciones compradas (compras_paquete) y dura
 *    los días del paquete (60 por defecto) y luego se elimina.
 * Primero se gasta la gratis y después las del paquete más antiguo.
 */
class PaquetesPublicacionService
{
    public const DIAS_GRATIS = 30;

    public const DIAS_PAGA = 60;

    /** Publicaciones gratis que la cuenta ya gastó (se cuentan en la cuenta: no se recuperan si la propiedad vence o se borra). */
    public function gratisUsadas(int $userId): int
    {
        return (int) User::whereKey($userId)->value('gratis_usadas');
    }

    public function gratisDisponibles(int $userId): int
    {
        $permitidas = (int) (User::whereKey($userId)->value('publicaciones_gratis') ?? 1);

        return max(0, $permitidas - $this->gratisUsadas($userId));
    }

    /** Publicaciones compradas que todavía no se han gastado. */
    public function cuposDisponibles(int $userId): int
    {
        $compras = CompraPaquete::where('user_id', $userId);

        return max(0, (int) $compras->sum('cantidad') - (int) (clone $compras)->sum('usadas'));
    }

    public function puedePublicar(int $userId): bool
    {
        return $this->gratisDisponibles($userId) > 0 || $this->cuposDisponibles($userId) > 0;
    }

    /**
     * Publica la propiedad gastando una gratis o una del paquete.
     * Devuelve 'gratis', 'paquete' o null si la cuenta no tiene con qué (la propiedad no se toca).
     */
    public function publicar(Propiedad $propiedad): ?string
    {
        return DB::transaction(function () use ($propiedad) {
            // Se bloquea la cuenta para que dos publicaciones a la vez no gasten la misma
            User::whereKey($propiedad->user_id)->lockForUpdate()->first();

            if ($this->gratisDisponibles((int) $propiedad->user_id) > 0) {
                $propiedad->forceFill([
                    'estado' => 'publicada',
                    'en_espera_pago' => false,
                    'es_gratis' => true,
                    'compra_paquete_id' => null,
                    'publicada_hasta' => now()->addDays(self::DIAS_GRATIS),
                ])->save();
                User::whereKey($propiedad->user_id)->increment('gratis_usadas');

                return 'gratis';
            }

            $compra = CompraPaquete::where('user_id', $propiedad->user_id)
                ->whereColumn('usadas', '<', 'cantidad')
                ->orderBy('id')->lockForUpdate()->first();
            if (! $compra) {
                return null;
            }

            $compra->increment('usadas');
            $propiedad->forceFill([
                'estado' => 'publicada',
                'en_espera_pago' => false,
                'es_gratis' => false,
                'compra_paquete_id' => $compra->id,
                'publicada_hasta' => now()->addDays($compra->dias ?: self::DIAS_PAGA),
            ])->save();

            return 'paquete';
        });
    }

    /** Al comprar un paquete: publica las propiedades que estaban "en espera de pago" (las más antiguas primero). */
    public function publicarEnEspera(int $userId): int
    {
        $publicadas = 0;
        $enEspera = Propiedad::where('user_id', $userId)->where('estado', 'borrador')
            ->where('en_espera_pago', true)->orderBy('id')->get();

        foreach ($enEspera as $propiedad) {
            if ($this->publicar($propiedad) === null) {
                break;
            }
            $publicadas++;
            AvisosGuardados::planActivado($propiedad, 'normal', $propiedad->publicada_hasta);
        }

        return $publicadas;
    }
}
