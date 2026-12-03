<?php

namespace App\Http\Controllers\Api\V1\Inmobiliaria;

use App\Models\Lead;
use App\Services\CorreoCuentaService;
use App\Models\Propiedad;
use App\Models\Role;
use App\Models\User;
use App\Models\Visita;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AgenteController extends BaseInmobiliariaController
{
    public function index(Request $request): JsonResponse
    {
        $ids = $this->idsPropiedades($request);
        $ahora = now();

        $comisiones = ComisionController::resumenPorAgente($this->inmobiliaria($request));

        $agentes = User::where('inmobiliaria_id', $this->inmobiliaria($request)->id)
            ->whereHas('role', fn ($q) => $q->where('nombre', 'agente'))
            ->orderBy('name')
            ->get()
            ->map(fn (User $a) => $this->formato($a) + [
                'propiedades' => Propiedad::whereIn('id', $ids)->where('agente_id', $a->id)->count(),
                'contactos' => Lead::whereIn('propiedad_id', $ids)->where('agente_id', $a->id)->count(),
                'visitas' => Visita::whereIn('propiedad_id', $ids)->where('agente_id', $a->id)
                    ->where('fecha', '>=', $ahora)->whereIn('estado', ['pendiente', 'confirmada'])->count(),
                'cierres' => $comisiones[$a->id]['cierres'] ?? 0,
                'comision_pendiente' => $comisiones[$a->id]['comision_pendiente'] ?? 0,
                'comision_pagada' => $comisiones[$a->id]['comision_pagada'] ?? 0,
            ]);

        return response()->json(['data' => $agentes->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'correo_respaldo' => ['required', 'email', 'max:255', 'different:email'],
            'telefono' => ['required', 'string', 'max:20'],
            'tipo_documento' => ['required', Rule::in(['CC'])],
            'numero_documento' => [
                'required', 'string', 'max:30',
                Rule::unique('users')->where(fn ($q) => $q->where('tipo_documento', $request->input('tipo_documento'))),
            ],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'correo_respaldo.required' => 'Escribe el correo de respaldo del agente.',
            'correo_respaldo.email' => 'Escribe un correo de respaldo válido.',
            'correo_respaldo.different' => 'El correo de respaldo debe ser distinto del correo del agente.',
            'numero_documento.unique' => 'Ya existe una cuenta con ese documento.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $agente = User::create([
            'name' => $datos['name'],
            'email' => $datos['email'],
            'password' => $datos['password'],
            'telefono' => $datos['telefono'],
            'correo_respaldo' => $datos['correo_respaldo'],
            'tipo_documento' => $datos['tipo_documento'],
            'numero_documento' => $datos['numero_documento'],
            'role_id' => Role::where('nombre', 'agente')->value('id'),
            'inmobiliaria_id' => $this->inmobiliaria($request)->id,
            'pais_residencia' => 'CO',
            'estado' => 'activo',
        ]);

        return response()->json(['message' => 'Agente agregado al equipo.', 'data' => $this->formato($agente)], 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $agente = $this->agentePropio($request, $id);
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'telefono' => ['required', 'string', 'max:20'],
            // Si no viene (o viene igual), el correo principal no cambia
            'email' => ['sometimes', 'required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($agente->id)],
            // Vacío = no se cambia. Si viene, debe ser un correo válido.
            'correo_respaldo' => ['nullable', 'email', 'max:255'],
        ], [
            'email.required' => 'Escribe el correo del agente.',
            'email.email' => 'Escribe un correo válido para el agente.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'correo_respaldo.email' => 'Escribe un correo de respaldo válido.',
        ]);

        $emailAnterior = $agente->email;
        $emailNuevo = filled($datos['email'] ?? null) ? $datos['email'] : $emailAnterior;
        $cambioEmail = strcasecmp($emailNuevo, $emailAnterior) !== 0;

        $respaldoNuevo = filled($datos['correo_respaldo'] ?? null) ? $datos['correo_respaldo'] : null;
        $habia = filled($agente->correo_respaldo);
        $cambioRespaldo = $respaldoNuevo !== null && strcasecmp($respaldoNuevo, (string) $agente->correo_respaldo) !== 0;

        // El correo principal y el de respaldo nunca pueden ser el mismo
        $respaldoFinal = $cambioRespaldo ? $respaldoNuevo : $agente->correo_respaldo;
        if (filled($respaldoFinal) && strcasecmp($respaldoFinal, $emailNuevo) === 0) {
            throw ValidationException::withMessages([
                'correo_respaldo' => 'El correo de respaldo debe ser distinto del correo del agente.',
            ]);
        }

        $agente->name = $datos['name'];
        $agente->telefono = $datos['telefono'];
        if ($cambioEmail) {
            $agente->email = $emailNuevo;
            $agente->remember_token = Str::random(60);
        }
        if ($cambioRespaldo) {
            $agente->correo_respaldo = $respaldoNuevo;
        }
        $agente->save();

        $mensaje = 'Datos del agente actualizados.';

        if ($cambioEmail) {
            $this->anotarEvento($request, $agente, 'correo_cambiado', 'La inmobiliaria cambió el correo principal del agente (de ' . $emailAnterior . ' a ' . $emailNuevo . ')');
            \App\Services\AvisosCuenta::correoPrincipal($agente, $request->user());

            // Aviso al correo anterior y enlace al correo nuevo para que el agente elija su propia contraseña.
            // Si algún correo no sale, el cambio ya quedó hecho: el aviso nunca lo deshace.
            try {
                CorreoCuentaService::correoPrincipalCambiado($agente, $emailAnterior, 'Lo cambió tu inmobiliaria. En el correo nuevo enviamos un enlace para que elijas tu propia contraseña si lo necesitas; tu contraseña actual sigue igual.');
            } catch (\Throwable $e) {
                report($e);
            }
            $enlace = false;
            try {
                $enlace = \App\Http\Controllers\Api\V1\RecuperarClaveController::enviarEnlace($agente, $request, 'enlace_enviado_inmobiliaria', 'Enviado por la inmobiliaria al cambiar el correo');
            } catch (\Throwable $e) {
                report($e);
            }
            $mensaje = $enlace
                ? 'Datos actualizados. Enviamos a ' . $emailNuevo . ' un enlace para que el agente elija su contraseña.'
                : 'Datos actualizados, pero no pudimos enviar el enlace a ' . $emailNuevo . '. Revisa que el correo esté bien escrito.';
        }

        if ($cambioRespaldo) {
            $this->anotarEvento($request, $agente, 'respaldo_actualizado', ($habia ? 'La inmobiliaria cambió' : 'La inmobiliaria agregó') . ' el correo de respaldo del agente');
            \App\Services\AvisosCuenta::respaldo($agente, $habia, $request->user());

            try {
                CorreoCuentaService::respaldoActualizado($agente, $respaldoNuevo);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['message' => $mensaje, 'data' => $this->formato($agente)]);
    }

    /** Deja anotado en eventos_seguridad lo que hizo la inmobiliaria sobre la cuenta del agente (lo lee Movimientos). */
    private function anotarEvento(Request $request, User $agente, string $tipo, string $detalle): void
    {
        DB::table('eventos_seguridad')->insert([
            'user_id'     => $agente->id,
            'tipo'        => $tipo,
            'ip'          => $request->ip(),
            'dispositivo' => mb_substr((string) $request->userAgent(), 0, 150),
            'fecha'       => now(),
            'detalle'     => mb_substr($detalle, 0, 250),
        ]);
    }

    public function clave(Request $request, $id): JsonResponse
    {
        $agente = $this->agentePropio($request, $id);
        $datos = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $agente->forceFill([
            'password' => $datos['password'],
            'remember_token' => Str::random(60),
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
        ])->save();

        \App\Services\AvisosCuenta::anotarClave($request, $agente, 'La inmobiliaria restableció la contraseña del agente');
        \App\Services\AvisosCuenta::clave($agente, $request->user());

        return response()->json(['message' => 'Contraseña de ' . $agente->name . ' restablecida. Compártela con el agente.']);
    }

    public function estado(Request $request, $id): JsonResponse
    {
        $agente = $this->agentePropio($request, $id);
        $datos = $request->validate(['estado' => ['required', Rule::in(['activo', 'inactivo'])]]);

        $agente->update(['estado' => $datos['estado']]);

        $liberadas = 0;
        if ($datos['estado'] === 'inactivo') {
            $liberadas = Propiedad::whereIn('id', $this->idsPropiedades($request))
                ->where('agente_id', $agente->id)->update(['agente_id' => null]);
        }

        return response()->json([
            'message' => $datos['estado'] === 'activo'
                ? 'Agente activado.'
                : 'Agente desactivado' . ($liberadas ? '; ' . $liberadas . ' propiedad(es) quedaron sin agente.' : '.'),
            'data' => $this->formato($agente),
        ]);
    }

    private function formato(User $a): array
    {
        return [
            'id' => $a->id,
            'nombre' => $a->name,
            'email' => $a->email,
            'telefono' => $a->telefono,
            'tipo_documento' => $a->tipo_documento,
            'numero_documento' => $a->numero_documento,
            'estado' => $a->estado,
            'respaldo' => $a->correo_respaldo,
            'desde' => $a->created_at?->toDateString(),
        ];
    }
}
