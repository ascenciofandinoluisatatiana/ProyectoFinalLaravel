<?php

namespace App\Console\Commands;

use App\Models\Membresia;
use App\Models\Propiedad;
use App\Services\Paneles\AvisosGuardados;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Vence las publicaciones (corre cada hora):
 *  - Al pasar "publicada_hasta" (30 días la gratis, 60 días las de paquete) la propiedad se ELIMINA del portal
 *    (borrado suave: queda guardada en la base de datos y se puede recuperar) y la cuenta recibe un aviso.
 *  - Una propiedad con una membresía vieja (Oro, Plata o Bronce) todavía vigente no se elimina hasta que esa membresía termine.
 *  - Se limpia cualquier posicionamiento viejo que haya quedado vencido.
 *
 *  php artisan propiedades:vencer-planes              (el que corre cada hora)
 *  php artisan propiedades:vencer-planes --solo-ver   (lista lo que haría, sin guardar nada)
 */
class VencerPlanesPublicacion extends Command
{
    protected $signature = 'propiedades:vencer-planes {--solo-ver : Solo lista lo que haría, sin guardar nada}';

    protected $description = 'Elimina las publicaciones vencidas (30 o 60 días) y quita el posicionamiento viejo vencido.';

    private const ZONA = 'America/Bogota';

    public function handle(): int
    {
        $soloVer = (bool) $this->option('solo-ver');
        $ahora = Carbon::now();
        $hoy = Carbon::now(self::ZONA)->toDateString();
        $aBorrador = 0;
        $sinPosicion = 0;

        // 1. Publicaciones vencidas (publicadas o pausadas)
        $vencidas = Propiedad::whereIn('estado', ['publicada', 'pausada'])
            ->whereNotNull('publicada_hasta')
            ->where('publicada_hasta', '<=', $ahora)
            ->get();

        foreach ($vencidas as $propiedad) {
            // Membresía vieja (Oro, Plata o Bronce) todavía vigente: la propiedad vive hasta que ella termine
            $finMembresia = Membresia::where('propiedad_id', $propiedad->id)->where('estado', 'activa')
                ->whereDate('fecha_fin', '>=', $hoy)->max('fecha_fin');

            if ($finMembresia) {
                $this->line('#' . $propiedad->id . ': sigue publicada hasta el ' . $finMembresia . ' (membresía vieja vigente).');
                if (! $soloVer) {
                    $propiedad->update(['publicada_hasta' => Carbon::parse($finMembresia, self::ZONA)->endOfDay()]);
                }
                continue;
            }

            $this->line('#' . $propiedad->id . ': se elimina (venció ' . $propiedad->publicada_hasta . ').');
            $aBorrador++;
            if (! $soloVer) {
                // El aviso se manda antes de eliminarla, mientras todavía se pueden leer sus datos
                AvisosGuardados::planVencido($propiedad, 'normal');
                $propiedad->delete();
            }
        }

        // 2. Posicionamientos vencidos
        $posVencidas = Propiedad::whereNotNull('posicionada_hasta')
            ->where('posicionada_hasta', '<=', $ahora)
            ->get();

        foreach ($posVencidas as $propiedad) {
            $this->line('#' . $propiedad->id . ': se quita el posicionamiento (venció ' . $propiedad->posicionada_hasta . ').');
            $sinPosicion++;
            if (! $soloVer) {
                $propiedad->update(['posicionada_hasta' => null]);
                AvisosGuardados::planVencido($propiedad, 'posicionamiento');
            }
        }

        $this->info(($soloVer ? '[Solo ver] ' : '') . 'Eliminadas: ' . $aBorrador . '. Sin posicionamiento: ' . $sinPosicion . '.');
        if (! $soloVer && ($aBorrador || $sinPosicion)) {
            Log::info('Planes de publicación vencidos', ['a_borrador' => $aBorrador, 'sin_posicion' => $sinPosicion]);
        }

        return self::SUCCESS;
    }
}
