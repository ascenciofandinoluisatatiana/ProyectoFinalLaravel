<?php

namespace App\Services;

use App\Models\Notificacion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Avisos dentro del portal (la campana) cuando cambia algo de seguridad de una cuenta:
 * el correo de respaldo y la contraseña.
 *
 *  - La persona dueña de la cuenta (vendedor, inmobiliaria, agente) recibe su aviso:
 *    "Cambiaste ..." si lo hizo ella, "Tu inmobiliaria cambió ..." si lo hizo su inmobiliaria.
 *  - Si un agente cambia algo de su cuenta, su inmobiliaria recibe el aviso.
 *  - El administrador no necesita copia aquí: su campana y Movimientos leen la tabla eventos_seguridad.
 *
 * Nunca rompe la acción original: todo va dentro de try/catch.
 */
class AvisosCuenta
{
    /** El correo de respaldo se agregó o se cambió. */
    public static function respaldo(User $cuenta, bool $habia, ?User $actor = null): void
    {
        self::avisar(
            $cuenta, $actor,
            propio: $habia ? 'Cambiaste tu correo de respaldo' : 'Agregaste tu correo de respaldo',
            deOtro: $habia ? 'Tu inmobiliaria cambió tu correo de respaldo' : 'Tu inmobiliaria agregó tu correo de respaldo',
            aLaInmobiliaria: fn (User $c) => ($habia ? 'El agente ' . $c->name . ' cambió su correo de respaldo' : 'El agente ' . $c->name . ' agregó su correo de respaldo'),
            tipo: 'respaldo'
        );
    }

    /** La contraseña se cambió (desde el perfil, o la restableció la inmobiliaria). */
    public static function clave(User $cuenta, ?User $actor = null): void
    {
        self::avisar(
            $cuenta, $actor,
            propio: 'Cambiaste tu contraseña',
            deOtro: 'Tu inmobiliaria restableció tu contraseña',
            aLaInmobiliaria: fn (User $c) => 'El agente ' . $c->name . ' cambió su contraseña',
            tipo: 'clave'
        );
    }

    /** La inmobiliaria cambió el correo principal del agente: el agente recibe el aviso en la campana. */
    public static function correoPrincipal(User $cuenta, User $actor): void
    {
        self::avisar(
            $cuenta, $actor,
            propio: 'Cambiaste tu correo principal',
            deOtro: 'Tu inmobiliaria cambió tu correo principal',
            aLaInmobiliaria: fn (User $c) => 'El agente ' . $c->name . ' cambió su correo principal',
            tipo: 'correo'
        );
    }

    /** Deja anotado en eventos_seguridad que la contraseña cambió (lo lee Movimientos y la campana del administrador). */
    public static function anotarClave(Request $request, User $cuenta, string $detalle): void
    {
        try {
            DB::table('eventos_seguridad')->insert([
                'user_id'     => $cuenta->id,
                'tipo'        => 'clave_cambiada',
                'ip'          => $request->ip(),
                'dispositivo' => mb_substr((string) $request->userAgent(), 0, 150),
                'fecha'       => now(),
                'detalle'     => $detalle,
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo anotar el cambio de contraseña: ' . $e->getMessage());
        }
    }

    private static function avisar(User $cuenta, ?User $actor, string $propio, string $deOtro, \Closure $aLaInmobiliaria, string $tipo): void
    {
        try {
            $rol = $cuenta->role?->nombre;
            $url = ['vendedor' => '/vendedor/perfil.html', 'inmobiliaria' => '/inmobiliaria/perfil.html', 'agente' => '/agente/perfil.html'][$rol] ?? null;
            if (! $url) {
                return;   // el administrador ve esto en su campana y en Movimientos
            }

            $loHizoElMismo = ! $actor || $actor->id === $cuenta->id;
            $clave = 'cuenta-' . $tipo . '-' . Str::uuid();

            Notificacion::crear($cuenta->id, $clave, 'cuenta', $loHizoElMismo ? $propio : $deOtro,
                $loHizoElMismo ? 'Si no fuiste tú, cambia tu contraseña de inmediato.' : 'Si no lo esperabas, habla con tu inmobiliaria.',
                $url, 'fa-shield-halved', 'normal');

            if ($rol === 'agente' && $loHizoElMismo && $cuenta->inmobiliaria_id) {
                Notificacion::crear((int) $cuenta->inmobiliaria_id, $clave . '-i', 'cuenta', $aLaInmobiliaria($cuenta),
                    'Aviso de seguridad de la cuenta de tu agente.', '/inmobiliaria/agentes.html', 'fa-shield-halved', 'normal');
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo guardar el aviso de cuenta: ' . $e->getMessage());
        }
    }
}
