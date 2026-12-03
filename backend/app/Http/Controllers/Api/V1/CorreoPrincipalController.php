<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CambioCorreo;
use App\Services\CodigosCorreo;
use App\Services\CorreoCuentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Cambiar el correo principal estando dentro de la cuenta (administrador, inmobiliaria y vendedor).
 *
 *   1) solicitar: la persona escribe el correo nuevo y su contraseña → le llega un código al correo NUEVO.
 *   2) confirmar: escribe el código → el correo cambia (la contraseña no se toca).
 *
 * El agente no lo hace aquí: su correo lo cambia su inmobiliaria.
 * Cada cambio avisa al correo anterior y al de respaldo, y queda en Movimientos y en las notificaciones.
 */
class CorreoPrincipalController extends Controller
{
    public function solicitar(Request $request): JsonResponse
    {
        $usuario = $request->user();

        $datos = $request->validate([
            'correo_nuevo' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string'],
        ], [
            'correo_nuevo.required' => 'Escribe el correo nuevo.',
            'correo_nuevo.email' => 'Escribe un correo válido (ejemplo: nombre@correo.com).',
            'password.required' => 'Escribe tu contraseña para confirmar.',
        ]);

        if (! Hash::check($datos['password'], $usuario->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña no es correcta.']);
        }

        $nuevo = $datos['correo_nuevo'];
        if (strcasecmp($nuevo, $usuario->email) === 0) {
            throw ValidationException::withMessages(['correo_nuevo' => 'Ese ya es tu correo principal.']);
        }
        if (filled($usuario->correo_respaldo) && strcasecmp($nuevo, $usuario->correo_respaldo) === 0) {
            throw ValidationException::withMessages(['correo_nuevo' => 'El correo nuevo debe ser distinto de tu correo de respaldo.']);
        }
        if (User::where('email', $nuevo)->exists()) {
            throw ValidationException::withMessages(['correo_nuevo' => 'Ya existe una cuenta con ese correo.']);
        }

        $codigo = CodigosCorreo::crear('cuenta:' . $usuario->id, ['nuevo' => $nuevo]);
        $salio = CorreoCuentaService::codigoCambioCorreo($usuario, $nuevo, $codigo,
            'Pediste cambiar el correo de tu cuenta en UMBRAL a este correo. Escribe este código en el portal para confirmarlo.');

        if (! $salio) {
            CodigosCorreo::olvidar('cuenta:' . $usuario->id);
            throw ValidationException::withMessages(['correo_nuevo' => 'No pudimos enviar el código a ese correo. Revisa que esté bien escrito.']);
        }

        return response()->json(['message' => 'Enviamos un código a ' . $nuevo . '. Escríbelo para confirmar el cambio. Vence en ' . CodigosCorreo::MINUTOS . ' minutos.']);
    }

    public function confirmar(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:12']], ['codigo.required' => 'Escribe el código que te enviamos.']);

        $guardado = CodigosCorreo::verificar('cuenta:' . $usuario->id, $datos['codigo']);
        if (! $guardado) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya venció. Pide uno nuevo.']);
        }

        CambioCorreo::aplicar($usuario, $guardado['nuevo'], $request,
            'Cambió su correo principal desde su perfil',
            'Lo cambiaste tú desde tu perfil, con un código enviado al correo nuevo. Tu contraseña sigue igual.');

        return response()->json([
            'message' => 'Listo, tu correo principal ahora es ' . $usuario->email . '.',
            'correo' => $usuario->email,
        ]);
    }
}
