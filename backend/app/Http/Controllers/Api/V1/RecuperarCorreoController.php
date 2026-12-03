<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CambioCorreo;
use App\Services\CodigosCorreo;
use App\Services\CorreoCuentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cuando la persona NO puede entrar (no recuerda su correo o ya no tiene acceso a él).
 * Todo parte de su correo de respaldo. Las respuestas son siempre las mismas, exista o no la cuenta,
 * para que nadie pueda averiguar qué correos están registrados.
 *
 * A) olvide:      le enviamos a su correo de respaldo cuál es su correo principal.
 * B) cambiar (solo administrador, inmobiliaria y vendedor):
 *      solicitar → código al correo de respaldo
 *      verificar → con el código bien se entrega un permiso temporal
 *      nuevo     → escribe el correo nuevo y le llega otro código a ese correo
 *      confirmar → con ese código el correo cambia (la contraseña NO se toca)
 */
class RecuperarCorreoController extends Controller
{
    /** Segundos que debe esperar la persona para pedir otro correo o código con el mismo correo de respaldo. */
    private const ESPERA = 120;

    private const MENSAJE_GENERAL = 'Si ese correo está registrado como respaldo de una cuenta, te enviamos ahí lo que necesitas. Revisa también la carpeta de spam.';

    /** A) "¿Olvidaste tu correo?" */
    public function olvide(Request $request): JsonResponse
    {
        $respaldo = $this->respaldoDe($request);

        if ($espera = $this->segundosDeEspera('olvide', $respaldo)) {
            return $this->hayQueEsperar($espera);
        }

        foreach ($this->cuentas($respaldo, false) as $cuenta) {
            CorreoCuentaService::correoPrincipalRecordado($cuenta);
            $this->evento($cuenta, 'correo_olvidado', 'Pidió que le recordáramos su correo principal', $request);
        }

        return response()->json(['message' => self::MENSAJE_GENERAL, 'segundos' => self::ESPERA]);
    }

    /** B-1) Código al correo de respaldo. */
    public function solicitar(Request $request): JsonResponse
    {
        $respaldo = $this->respaldoDe($request);

        if ($espera = $this->segundosDeEspera('cambiar', $respaldo)) {
            return $this->hayQueEsperar($espera);
        }

        $cuentas = $this->cuentas($respaldo, true);
        // Si dos cuentas comparten el respaldo no se sabe cuál es: no se envía nada (se resuelve con soporte)
        if ($cuentas->count() === 1) {
            $cuenta = $cuentas->first();
            $codigo = CodigosCorreo::crear('rec:' . $respaldo, ['user' => $cuenta->id]);
            CorreoCuentaService::codigoCambioCorreo($cuenta, $respaldo, $codigo,
                'Alguien pidió cambiar el correo de tu cuenta en UMBRAL y lo hizo con este correo de respaldo. Escribe este código en el portal para continuar.');
        }

        return response()->json([
            'message' => 'Si ese correo es el respaldo de una cuenta, te enviamos un código. Revisa también la carpeta de spam.',
            'segundos' => self::ESPERA,
        ]);
    }

    /** B-2) Con el código del respaldo bien, se entrega un permiso temporal. */
    public function verificar(Request $request): JsonResponse
    {
        $respaldo = $this->respaldoDe($request);
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:12']], ['codigo.required' => 'Escribe el código que te enviamos.']);

        $guardado = CodigosCorreo::verificar('rec:' . $respaldo, $datos['codigo']);
        if (! $guardado) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya venció. Pide uno nuevo.']);
        }

        $permiso = Str::random(48);
        Cache::put('rec-permiso:' . $permiso, ['user' => $guardado['user']], now()->addMinutes(CodigosCorreo::MINUTOS));

        return response()->json(['permiso' => $permiso, 'message' => 'Código correcto. Ahora escribe tu correo nuevo.']);
    }

    /** B-3) Correo nuevo: le llega un código a ese correo. */
    public function nuevo(Request $request): JsonResponse
    {
        $cuenta = $this->cuentaDelPermiso($request);

        $datos = $request->validate([
            'correo_nuevo' => ['required', 'email', 'max:150'],
        ], [
            'correo_nuevo.required' => 'Escribe el correo nuevo.',
            'correo_nuevo.email' => 'Escribe un correo válido (ejemplo: nombre@correo.com).',
        ]);

        $nuevo = $datos['correo_nuevo'];
        if (strcasecmp($nuevo, $cuenta->email) === 0) {
            throw ValidationException::withMessages(['correo_nuevo' => 'Ese ya es el correo principal de la cuenta.']);
        }
        if (strcasecmp($nuevo, (string) $cuenta->correo_respaldo) === 0) {
            throw ValidationException::withMessages(['correo_nuevo' => 'El correo nuevo debe ser distinto del correo de respaldo.']);
        }
        if (User::where('email', $nuevo)->exists()) {
            throw ValidationException::withMessages(['correo_nuevo' => 'Ya existe una cuenta con ese correo.']);
        }

        $codigo = CodigosCorreo::crear('rec-nuevo:' . $request->input('permiso'), ['user' => $cuenta->id, 'nuevo' => $nuevo]);
        $salio = CorreoCuentaService::codigoCambioCorreo($cuenta, $nuevo, $codigo,
            'Estás cambiando el correo de tu cuenta en UMBRAL a este correo. Escribe este código en el portal para confirmarlo.');

        if (! $salio) {
            CodigosCorreo::olvidar('rec-nuevo:' . $request->input('permiso'));
            throw ValidationException::withMessages(['correo_nuevo' => 'No pudimos enviar el código a ese correo. Revisa que esté bien escrito.']);
        }

        return response()->json(['message' => 'Enviamos un código a ' . $nuevo . '. Escríbelo para terminar.']);
    }

    /** B-4) Con el código del correo nuevo, el correo cambia. */
    public function confirmar(Request $request): JsonResponse
    {
        $cuenta = $this->cuentaDelPermiso($request);
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:12']], ['codigo.required' => 'Escribe el código que te enviamos.']);

        $permiso = (string) $request->input('permiso');
        $guardado = CodigosCorreo::verificar('rec-nuevo:' . $permiso, $datos['codigo']);
        if (! $guardado || (int) $guardado['user'] !== $cuenta->id) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya venció. Pide uno nuevo.']);
        }

        CambioCorreo::aplicar($cuenta, $guardado['nuevo'], $request,
            'Cambió su correo principal sin poder entrar (códigos al correo de respaldo y al correo nuevo)',
            'El cambio se hizo con un código enviado a tu correo de respaldo y otro enviado al correo nuevo. Tu contraseña sigue igual.');

        Cache::forget('rec-permiso:' . $permiso);

        return response()->json(['message' => 'Listo, tu correo principal ahora es ' . $cuenta->email . '. Ya puedes iniciar sesión con él y con tu misma contraseña.']);
    }

    /* ------------------------------------------------------------------ */

    private function respaldoDe(Request $request): string
    {
        $datos = $request->validate(['correo_respaldo' => ['required', 'email', 'max:255']], [
            'correo_respaldo.required' => 'Escribe tu correo de respaldo.',
            'correo_respaldo.email' => 'Escribe un correo válido (ejemplo: nombre@correo.com).',
        ]);

        return mb_strtolower(trim($datos['correo_respaldo']));
    }

    /** Cuentas activas con ese respaldo. $soloSinAgentes: el cambio sin entrar no es para agentes (lo cambia su inmobiliaria). */
    private function cuentas(string $respaldo, bool $soloSinAgentes)
    {
        $roles = $soloSinAgentes ? ['administrador', 'inmobiliaria', 'vendedor'] : User::ROLES_PANEL;

        return User::whereRaw('lower(correo_respaldo) = ?', [$respaldo])
            ->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', '!=', 'inactivo'))
            ->whereHas('role', fn ($q) => $q->whereIn('nombre', $roles))
            ->limit(5)->get();
    }

    /**
     * Espera entre solicitudes con el mismo correo de respaldo (evita llenar un buzón de mensajes).
     * Devuelve 0 si ya puede pedir (y arranca la espera) o los segundos que faltan.
     * La espera corre exista o no la cuenta, así la respuesta no revela qué correos están registrados.
     */
    private function segundosDeEspera(string $tipo, string $respaldo): int
    {
        $llave = 'rec-limite:' . $tipo . ':' . sha1($respaldo);
        $fin = now()->timestamp + self::ESPERA;

        if (Cache::add($llave, $fin, self::ESPERA)) {
            return 0;
        }

        return max(1, (int) Cache::get($llave, $fin) - now()->timestamp);
    }

    private function hayQueEsperar(int $segundos): JsonResponse
    {
        $m = intdiv($segundos, 60);
        $s = str_pad((string) ($segundos % 60), 2, '0', STR_PAD_LEFT);

        return response()->json([
            'message' => 'Ya enviamos un mensaje a ese correo. Podrás pedir otro en ' . $m . ':' . $s . ' minutos.',
            'segundos' => $segundos,
        ], 429);
    }

    private function cuentaDelPermiso(Request $request): User
    {
        $permiso = (string) $request->input('permiso');
        $guardado = $permiso !== '' ? Cache::get('rec-permiso:' . $permiso) : null;
        $cuenta = $guardado ? User::find($guardado['user']) : null;

        if (! $cuenta) {
            throw ValidationException::withMessages(['codigo' => 'La sesión de recuperación venció. Empieza de nuevo.']);
        }

        return $cuenta;
    }

    private function evento(User $cuenta, string $tipo, string $detalle, Request $request): void
    {
        try {
            DB::table('eventos_seguridad')->insert([
                'user_id' => $cuenta->id,
                'tipo' => $tipo,
                'ip' => $request->ip(),
                'dispositivo' => mb_substr((string) $request->userAgent(), 0, 150),
                'fecha' => now(),
                'detalle' => $detalle,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
