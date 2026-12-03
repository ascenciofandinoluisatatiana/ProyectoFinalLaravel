<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cambia el correo principal de una cuenta cuando la persona ya confirmó con su código.
 * Solo cambia el correo: la contraseña NO se toca.
 *
 * Deja el rastro completo:
 *  - eventos_seguridad (Movimientos y campana del administrador)
 *  - notificación dentro del portal para la persona
 *  - correo de aviso al correo anterior y al correo de respaldo
 */
class CambioCorreo
{
    /**
     * @param  string  $detalle   lo que queda anotado en Movimientos
     * @param  string  $queOcurrio  frase para el correo de aviso ("Lo cambiaste tú con un código...")
     */
    public static function aplicar(User $cuenta, string $nuevo, Request $request, string $detalle, string $queOcurrio): void
    {
        $nuevo = mb_strtolower(trim($nuevo));

        if (User::where('email', $nuevo)->where('id', '!=', $cuenta->id)->exists()) {
            throw ValidationException::withMessages(['correo_nuevo' => 'Ya existe una cuenta con ese correo.']);
        }
        if (filled($cuenta->correo_respaldo) && strcasecmp($cuenta->correo_respaldo, $nuevo) === 0) {
            throw ValidationException::withMessages(['correo_nuevo' => 'El correo nuevo debe ser distinto de tu correo de respaldo.']);
        }

        $anterior = $cuenta->email;
        $cuenta->email = $nuevo;
        $cuenta->remember_token = Str::random(60);
        $cuenta->save();

        DB::table('eventos_seguridad')->insert([
            'user_id'     => $cuenta->id,
            'tipo'        => 'correo_cambiado',
            'ip'          => $request->ip(),
            'dispositivo' => mb_substr((string) $request->userAgent(), 0, 150),
            'fecha'       => now(),
            'detalle'     => mb_substr($detalle . ' (de ' . $anterior . ' a ' . $nuevo . ')', 0, 250),
        ]);

        AvisosCuenta::correoPrincipal($cuenta, $cuenta);

        // Si algún correo no sale, el cambio ya quedó hecho: el aviso nunca lo deshace
        try {
            CorreoCuentaService::correoPrincipalCambiado($cuenta, $anterior, $queOcurrio);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
