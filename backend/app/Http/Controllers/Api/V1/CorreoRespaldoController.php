<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CorreoCuentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Correo de respaldo de la cuenta (sirve para los 4 paneles: administrador, inmobiliaria, vendedor y agente).
 *
 * GET  /api/v1/{panel}/cuenta/respaldo   → ¿ya tiene respaldo? (se devuelve tapado: j***@gmail.com)
 * POST /api/v1/{panel}/cuenta/respaldo   { password, correo_respaldo } → lo agrega o lo cambia
 *
 * Para agregar o cambiar el respaldo se pide la contraseña actual: así, si alguien se encuentra una sesión
 * abierta, no puede dejar su propio correo como respaldo. Cada cambio se avisa por correo al correo principal
 * y queda anotado en eventos_seguridad (el administrador lo ve en Movimientos).
 */
class CorreoRespaldoController extends Controller
{
    public function ver(Request $request): JsonResponse
    {
        $usuario = $request->user();

        return response()->json([
            'tiene'   => filled($usuario->correo_respaldo),
            'correo'  => filled($usuario->correo_respaldo) ? $usuario->correo_respaldo : null,
            'principal' => $usuario->email,
        ]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $usuario = $request->user();

        $datos = $request->validate([
            'password'        => ['required', 'string'],
            'correo_respaldo' => ['required', 'email', 'max:255'],
        ], [
            'password.required'        => 'Escribe tu contraseña para confirmar el cambio.',
            'correo_respaldo.required' => 'Escribe tu correo de respaldo.',
            'correo_respaldo.email'    => 'Escribe un correo de respaldo válido.',
        ]);

        if (! Hash::check($datos['password'], $usuario->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña no es correcta.']);
        }

        if (mb_strtolower($datos['correo_respaldo']) === mb_strtolower((string) $usuario->email)) {
            throw ValidationException::withMessages(['correo_respaldo' => 'El correo de respaldo debe ser distinto de tu correo principal.']);
        }

        $habia = filled($usuario->correo_respaldo);
        $usuario->correo_respaldo = $datos['correo_respaldo'];
        $usuario->save();

        DB::table('eventos_seguridad')->insert([
            'user_id'     => $usuario->id,
            'tipo'        => 'respaldo_actualizado',
            'ip'          => $request->ip(),
            'dispositivo' => mb_substr((string) $request->userAgent(), 0, 150),
            'fecha'       => now(),
            'detalle'     => $habia ? 'Cambió su correo de respaldo' : 'Agregó su correo de respaldo',
        ]);

        \App\Services\AvisosCuenta::respaldo($usuario, $habia, $usuario);

        // Si el correo no sale, el cambio ya quedó hecho: el aviso nunca lo deshace
        try {
            CorreoCuentaService::respaldoActualizado($usuario, $datos['correo_respaldo']);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'message' => $habia ? 'Cambiamos tu correo de respaldo.' : 'Guardamos tu correo de respaldo.',
            'tiene'   => true,
            'correo'  => $usuario->correo_respaldo,
        ]);
    }

    /** ana.perez@gmail.com → an***@gmail.com */
    public static function tapar(string $correo): string
    {
        [$local, $dominio] = array_pad(explode('@', $correo, 2), 2, '');
        $ver = mb_substr($local, 0, min(2, max(1, mb_strlen($local) - 1)));

        return $ver . '***@' . $dominio;
    }
}
