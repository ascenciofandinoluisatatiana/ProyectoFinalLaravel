<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\VerificarDocumentoIdentidad;
use App\Models\Role;
use App\Models\User;
use App\Models\Verificacion;
use App\Support\Nit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_INTENTOS = 5;        // intentos fallidos antes de bloquear
    private const MINUTOS_BLOQUEO = 15;    // minutos que dura el bloqueo

    // Foto del documento de identidad que se sube al registrarse
    private const DOC_MAX_KB = 5120;       // 5 MB
    private const DOC_TIPOS = [            // tipo real de la imagen => extensión con la que se guarda
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * POST /api/v1/login
     * Recibe correo y contraseña. Si son correctos, responde con los datos del usuario y su rol.
     *
     * Estados posibles de una cuenta:
     *   - pendiente  → creada pero no aprobada por el administrador todavía
     *   - activo     → aprobada: puede entrar
     *   - inactivo   → rechazada o desactivada: no puede entrar
     */
    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $usuario = User::with('role')->where('email', $datos['email'])->first();

                // Cuenta bloqueada temporalmente por demasiados intentos fallidos
        if ($usuario && $usuario->bloqueado_hasta && now()->lt($usuario->bloqueado_hasta)) {
            $minutos = (int) ceil(now()->diffInSeconds($usuario->bloqueado_hasta, true) / 60);

            return response()->json([
                'message' => "Tu cuenta está bloqueada temporalmente por varios intentos fallidos. Intenta de nuevo en {$minutos} minuto(s).",
                'bloqueado_minutos' => $minutos,
            ], 423);
        }

        // Correo que no existe, o contraseña mal
        if (! $usuario || ! Hash::check($datos['password'], $usuario->password)) {
            // Correo que no existe: se le avisa y el intento queda anotado (no hay cuenta que bloquear)
            if (! $usuario) {
                $this->registrarEvento($request, null, 'login_fallido', 'Correo no registrado: ' . mb_substr($datos['email'], 0, 120));

                return response()->json([
                    'message' => 'Este correo no está registrado.',
                    'codigo'  => 'correo_no_registrado',
                ], 401);
            }

            if ($usuario) {
                $intentos = $usuario->intentos_fallidos + 1;
                $bloquear = $intentos >= self::MAX_INTENTOS;

                DB::table('users')->where('id', $usuario->id)->update([
                    'intentos_fallidos' => $bloquear ? 0 : $intentos,
                    'bloqueado_hasta'   => $bloquear ? now()->addMinutes(self::MINUTOS_BLOQUEO) : null,
                ]);

                $this->registrarEvento(
                    $request,
                    $usuario->id,
                    $bloquear ? 'cuenta_bloqueada' : 'login_fallido',
                    $bloquear ? 'Bloqueada ' . self::MINUTOS_BLOQUEO . ' minutos tras ' . self::MAX_INTENTOS . ' intentos fallidos'
                              : "Contraseña incorrecta (intento {$intentos} de " . self::MAX_INTENTOS . ')'
                );

                return $this->respuestaFallo($intentos, $bloquear);
            }

            return response()->json(['message' => 'Correo o contraseña incorrectos.'], 401);
        }

        // Clave correcta: se borra la cuenta de intentos fallidos
        if ($usuario->intentos_fallidos > 0 || $usuario->bloqueado_hasta) {
            DB::table('users')->where('id', $usuario->id)->update([
                'intentos_fallidos' => 0,
                'bloqueado_hasta'   => null,
            ]);
        }

        // Soporte (proceso del sistema) e invitado no inician sesión con formulario
        if ($usuario->tieneRol('soporte', 'invitado') || $usuario->role === null) {
            return response()->json(['message' => 'Esta cuenta no puede iniciar sesión aquí.'], 403);
        }

        // Cuenta pendiente: creada pero aún no aprobada por el administrador
        // Código 202 (Accepted): la petición fue válida pero el resultado aún está pendiente.
        // El frontend distingue este caso del 401 para mostrar la pantalla de espera.
        if ($usuario->estado === 'pendiente') {
            return response()->json([
                'message' => 'Tu cuenta está pendiente de aprobación por el administrador. Te avisaremos cuando esté lista.',
                'estado'  => 'pendiente',
            ], 202);
        }

        // Cuenta desactivada o rechazada
        if ($usuario->estado === 'inactivo') {
            return response()->json([
                'message' => 'Tu cuenta ha sido desactivada. Contacta al administrador si crees que es un error.',
                'estado'  => 'inactivo',
            ], 403);
        }

        // Entró bien: queda anotado en el historial (Movimientos del administrador)
        // (el administrador se anota aparte, cuando termina de poner el código de verificación)
        if (! $usuario->tieneRol('administrador')) {
            $this->registrarEvento($request, $usuario->id, 'inicio_sesion', 'Panel de ' . ($usuario->role?->nombre ?? 'usuario'));
        }

        return response()->json([
            'message' => 'Inicio de sesión correcto.',
            'usuario' => [
                'id'     => $usuario->id,
                'nombre' => $usuario->name,
                'email'  => $usuario->email,
                'rol'    => $usuario->role?->nombre,
            ],
        ]);
    }

    /** Respuesta de un intento fallido: 401 con el número de intento, o 423 si ya se bloqueó. */
    private function respuestaFallo(int $intentos, bool $bloqueada): JsonResponse
    {
        if ($bloqueada) {
            return response()->json([
                'message' => 'Cuenta bloqueada durante ' . self::MINUTOS_BLOQUEO . ' minutos por varios intentos fallidos.',
                'bloqueado_minutos' => self::MINUTOS_BLOQUEO,
            ], 423);
        }

        return response()->json([
            'message' => 'Correo o contraseña incorrectos.',
            'intento' => $intentos,
            'max_intentos' => self::MAX_INTENTOS,
        ], 401);
    }

    /** Anota un evento de seguridad (intento fallido, bloqueo, inicio de sesión). Nunca debe romper el login. */
    private function registrarEvento(Request $request, ?int $userId, string $tipo, ?string $detalle = null): void
    {
        try {
            DB::table('eventos_seguridad')->insert([
                'user_id'     => $userId,
                'tipo'        => $tipo,
                'ip'          => $request->ip(),
                'dispositivo' => mb_substr((string) $request->userAgent(), 0, 150),   // la columna acepta 150
                'detalle'     => $detalle !== null ? mb_substr($detalle, 0, 255) : null,
                'fecha'       => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo guardar el evento de seguridad: ' . $e->getMessage(), ['tipo' => $tipo]);
        }
    }

    /**
     * GET /api/v1/estado-cuenta?email=...
     * La pantalla de espera consulta esto cada N segundos para saber si la cuenta ya fue
     * aprobada o rechazada (por la IA o por el administrador) y si ya pasó a soporte (en_soporte).
     * Solo devuelve el estado, nunca datos sensibles.
     */
    public function estadoCuenta(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $usuario = User::where('email', $request->input('email'))
            ->select('id', 'estado', 'created_at')
            ->first();

        if (! $usuario) {
            // No revelamos si el correo existe o no
            return response()->json(['estado' => 'desconocido']);
        }

        $respuesta = ['estado' => $usuario->estado];

        // Cuenta pendiente: ¿ya la tiene el equipo de soporte (24 a 48 horas)?
        // Pasa a soporte si la IA la dejó en revisión, si la IA no estuvo disponible,
        // o si pasaron más de 5 minutos sin que la IA decidiera.
        if ($usuario->estado === 'pendiente') {
            $doc = DB::table('documentos_identidad')
                ->where('user_id', $usuario->id)
                ->orderByDesc('id')
                ->first(['ia_estado', 'ia_revisado_en']);

            $respuesta['en_soporte'] = ! $doc
                || in_array($doc->ia_estado, ['revision', 'no_disponible'], true)
                || (! $doc->ia_revisado_en && $usuario->created_at && $usuario->created_at->lt(now()->subMinutes(5)));
        }

        // Cuenta rechazada: la pantalla de espera muestra el motivo que escribió el administrador
        if ($usuario->estado === 'inactivo') {
            $ultima = Verificacion::where('user_id', $usuario->id)->orderByDesc('id')->first();
            if ($ultima && $ultima->decision === 'rechazada' && $ultima->motivo) {
                $respuesta['motivo'] = $ultima->motivo;
            }
        }

        return response()->json($respuesta);
    }

    /**
     * POST /api/v1/registro
     * Crea una cuenta nueva para quien quiere publicar inmuebles:
     *   - tipo_cuenta = persona       → rol "vendedor"     (documento CC o CE)
     *   - tipo_cuenta = inmobiliaria  → rol "inmobiliaria" (documento NIT + representante legal)
     *
     * La cuenta se crea con estado "pendiente": el administrador debe aprobarla
     * antes de que el usuario pueda iniciar sesión en su panel (RF-009, RF-010, RF-011).
     *
     * Solo se acepta a quien declara residir en Colombia (RF-030 y RF-031).
     *
     * Además, quien se registra sube la foto de su documento (cédula o RUT), que se guarda
     * en el Object Storage privado y se anota en la tabla documentos_identidad.
     * Al terminar se manda a revisar con la IA en segundo plano (VerificarDocumentoIdentidad):
     * ella aprueba o rechaza la cuenta sola; si falla, queda pendiente para el administrador.
     *
     * Una cuenta que la IA ya rechazó se reemplaza si la persona vuelve a registrarse con el
     * mismo correo o documento (el historial del administrador se conserva).
     */
    public function register(Request $request): JsonResponse
    {
        // RF-030: solo Colombia puede registrarse para publicar.
        // La regla se aplica aquí, en el servidor, y no solo en la pantalla.
        if ($request->input('pais_residencia') !== 'CO') {
            Log::warning('Registro rechazado: país no permitido', [
                'pais'  => $request->input('pais_residencia'),
                'email' => $request->input('email'),
                'ip'    => $request->ip(),
            ]);

            return response()->json([
                'message' => 'La publicación de inmuebles solo está disponible en Colombia.',
            ], 403);
        }

        $esInmobiliaria = $request->input('tipo_cuenta') === 'inmobiliaria';

        // Cuentas que la IA ya rechazó con este correo o documento: no cuentan como "ya registrado"
        $reemplazables = $this->cuentasRechazadasPorIA(
            (string) $request->input('email'),
            (string) $request->input('tipo_documento'),
            (string) $request->input('numero_documento')
        );

        $datos = $request->validate([
            'tipo_cuenta'       => ['required', 'in:persona,inmobiliaria'],
            'name'              => ['required', 'string', 'max:255'],
            'email'             => ['required', 'email', 'max:255', Rule::unique('users', 'email')->whereNotIn('id', $reemplazables)],
            'correo_respaldo'   => ['required', 'email', 'max:255', 'different:email'],
            'telefono'          => ['required', 'string', 'max:20'],
            'tipo_documento'    => ['required', 'string', Rule::in($esInmobiliaria ? ['NIT'] : ['CC', 'CE'])],
            'numero_documento'  => ['required', 'string', 'max:30'],
            'representante_legal' => [Rule::requiredIf($esInmobiliaria), 'nullable', 'string', 'max:255'],
            'password'          => ['required', 'string', 'min:8', 'confirmed'],
            'idioma_preferido'  => ['nullable', 'string', 'size:2', 'exists:idiomas,codigo'],
            'acepta_terminos'   => ['nullable', 'boolean'],
            'acepta_datos'      => ['nullable', 'boolean'],
            'documento'         => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . self::DOC_MAX_KB],
        ], [
            'correo_respaldo.required'  => 'Escribe tu correo de respaldo.',
            'correo_respaldo.email'     => 'Escribe un correo de respaldo válido.',
            'correo_respaldo.different' => 'El correo de respaldo debe ser distinto de tu correo principal.',
            'documento.required' => 'Sube la foto de tu documento.',
            'documento.file'     => 'Sube la foto de tu documento.',
            'documento.uploaded' => 'No se pudo subir la foto. Revisa que pese máximo 5 MB.',
            'documento.mimes'    => 'La foto debe ser JPG, PNG o WebP.',
            'documento.max'      => 'La foto pesa más de 5 MB. Sube una más liviana.',
        ]);

        // Se revisa el contenido real del archivo (no solo el nombre): debe ser una imagen de verdad
        $archivo = $request->file('documento');
        $tipoReal = $this->tipoRealImagen($archivo);
        if ($tipoReal === null) {
            throw ValidationException::withMessages(['documento' => 'La foto debe ser JPG, PNG o WebP.']);
        }

        // NIT de inmobiliaria: formato y dígito de verificación (si lo escribió), antes de gastar una llamada a la IA
        if ($esInmobiliaria) {
            if (! Nit::formatoValido($datos['numero_documento'])) {
                throw ValidationException::withMessages(['numero_documento' => 'El NIT debe tener 9 o 10 números, con o sin dígito de verificación (900123456-7).']);
            }
            if (! Nit::digitoCorrecto($datos['numero_documento'])) {
                throw ValidationException::withMessages(['numero_documento' => 'El dígito de verificación del NIT no es correcto. Revisa el número.']);
            }
        }

        // El mismo tipo y número de documento no puede registrarse dos veces
        $documentoOcupado = User::where('tipo_documento', $datos['tipo_documento'])
            ->where('numero_documento', $datos['numero_documento'])
            ->whereNotIn('id', $reemplazables)
            ->exists();

        if ($documentoOcupado) {
            // Error del campo: el formulario lo muestra debajo del número de documento
            throw ValidationException::withMessages(['numero_documento' => 'Este documento ya está registrado.']);
        }

        // Se retiran las cuentas que la IA rechazó antes (con su foto); su decisión sigue en el historial
        foreach ($reemplazables as $idViejo) {
            $this->retirarCuentaRechazada($idViejo);
        }

        $usuario = User::create([
            'name'               => $datos['name'],
            'email'              => $datos['email'],
            'password'           => $datos['password'],
            'role_id'            => Role::where('nombre', $esInmobiliaria ? 'inmobiliaria' : 'vendedor')->value('id'),
            'telefono'           => $datos['telefono'],
            'correo_respaldo'    => $datos['correo_respaldo'],
            'tipo_documento'     => $datos['tipo_documento'],
            'numero_documento'   => $datos['numero_documento'],
            'representante_legal' => $esInmobiliaria ? $datos['representante_legal'] : null,
            'pais_residencia'    => 'CO',
            'estado'             => 'pendiente', // Espera aprobación del administrador
        ]);

        // Foto del documento: al Object Storage privado y a la tabla documentos_identidad.
        // Si algo falla, la cuenta no queda creada a medias.
        $ruta = null;
        try {
            $ruta = 'documentos-identidad/' . $usuario->id . '-' . (Str::slug($usuario->name) ?: 'usuario')
                  . '/' . now()->format('Ymd-His') . '.' . self::DOC_TIPOS[$tipoReal];

            Storage::disk('documentos')->put($ruta, file_get_contents($archivo->getRealPath()), 'private');

            DB::table('documentos_identidad')->insert([
                'user_id'      => $usuario->id,
                'tipo'         => $esInmobiliaria ? 'nit' : 'cedula',
                'archivo_url'  => $ruta,
                'cifrado'      => false,
                'fecha_carga'  => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Registro: no se pudo guardar el documento de identidad: ' . $e->getMessage(), ['user_id' => $usuario->id]);

            if ($ruta) {
                try { Storage::disk('documentos')->delete($ruta); } catch (\Throwable $x) { /* nada que hacer */ }
            }
            $usuario->delete();

            return response()->json([
                'message' => 'No pudimos guardar tu documento. Intenta de nuevo en unos minutos.',
            ], 503);
        }

        // Idioma preferido (opcional): se guarda solo si el formulario lo envía
        if (! empty($datos['idioma_preferido'])) {
            DB::table('users')->where('id', $usuario->id)->update([
                'idioma_preferido' => $datos['idioma_preferido'],
            ]);
        }

        // Aceptaciones legales (opcionales): una fila por cada casilla marcada.
        // La versión "1.0" es provisional hasta que el equipo defina los textos oficiales.
        $aceptaciones = [
            'terminos'         => $datos['acepta_terminos'] ?? false,
            'datos_personales' => $datos['acepta_datos'] ?? false,
        ];

        foreach ($aceptaciones as $tipo => $acepto) {
            if ($acepto) {
                DB::table('aceptaciones_legales')->insert([
                    'user_id' => $usuario->id,
                    'tipo'    => $tipo,
                    'version' => '1.0',
                    'fecha'   => now(),
                    'ip'      => $request->ip(),
                ]);
            }
        }

        // La IA revisa el documento en segundo plano. Si no se pudo mandar a revisar,
        // la cuenta igual queda pendiente para el administrador.
        try {
            VerificarDocumentoIdentidad::dispatch($usuario->id);
        } catch (\Throwable $e) {
            Log::error('Registro: no se pudo mandar el documento a revisar con la IA: ' . $e->getMessage(), ['user_id' => $usuario->id]);
        }

        // Respondemos 201 con estado "pendiente" para que el frontend
        // muestre la pantalla de espera en vez de redirigir al panel.
        return response()->json([
            'message' => 'Cuenta creada. Estamos revisando tu documento y te avisaremos por correo cuando tu cuenta esté lista.',
            'estado'  => 'pendiente',
            'usuario' => [
                'id'     => $usuario->id,
                'nombre' => $usuario->name,
                'email'  => $usuario->email,
                'rol'    => $usuario->role?->nombre,
            ],
        ], 201);
    }

    /**
     * Mira el contenido del archivo (no su nombre) y devuelve su tipo real
     * ('image/jpeg', 'image/png' o 'image/webp'). Devuelve null si no es una imagen de esos tipos.
     */
    private function tipoRealImagen(UploadedFile $archivo): ?string
    {
        $info = @getimagesize($archivo->getRealPath());
        if ($info === false || empty($info['mime'])) {
            return null;
        }

        return array_key_exists($info['mime'], self::DOC_TIPOS) ? $info['mime'] : null;
    }

    /**
     * IDs de cuentas con este correo o documento que la IA ya rechazó (la última decisión fue
     * un rechazo automático). Esas cuentas se pueden reemplazar al volver a registrarse.
     * Si el rechazo lo hizo el administrador, o la cuenta está activa o pendiente, no se toca.
     */
    private function cuentasRechazadasPorIA(string $email, string $tipoDocumento, string $numeroDocumento): array
    {
        $candidatas = User::where('estado', 'inactivo')
            ->where(function ($consulta) use ($email, $tipoDocumento, $numeroDocumento) {
                $consulta->where('email', $email);
                if ($tipoDocumento !== '' && $numeroDocumento !== '') {
                    $consulta->orWhere(function ($doc) use ($tipoDocumento, $numeroDocumento) {
                        $doc->where('tipo_documento', $tipoDocumento)->where('numero_documento', $numeroDocumento);
                    });
                }
            })
            ->pluck('id');

        return $candidatas->filter(function ($id) {
            $ultima = Verificacion::where('user_id', $id)->orderByDesc('id')->first();

            return $ultima && $ultima->origen === 'ia' && $ultima->decision === 'rechazada';
        })->values()->all();
    }

    /** Borra la foto del Object Storage y la cuenta rechazada por la IA (el historial queda con su foto de nombre y correo). */
    private function retirarCuentaRechazada(int $id): void
    {
        try {
            $rutas = DB::table('documentos_identidad')->where('user_id', $id)->pluck('archivo_url');
            foreach ($rutas as $ruta) {
                try {
                    Storage::disk('documentos')->delete($ruta);
                } catch (\Throwable $e) {
                    Log::warning('No se pudo borrar la foto de una cuenta rechazada: ' . $e->getMessage(), ['user_id' => $id]);
                }
            }

            User::whereKey($id)->delete();
        } catch (\Throwable $e) {
            Log::error('No se pudo reemplazar la cuenta rechazada: ' . $e->getMessage(), ['user_id' => $id]);

            throw ValidationException::withMessages(['email' => 'Este correo ya está registrado.']);
        }
    }
}