<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CompraPaquete;
use App\Models\PaquetePublicacion;
use App\Models\Propiedad;
use App\Services\Pagos\PagoService;
use App\Services\Publicaciones\PaquetesPublicacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Paquetes de publicación, para vendedores e inmobiliarias (cada uno con su cuenta):
 *   GET  /paquetes-publicacion          → paquetes activos con su precio, publicaciones disponibles, compras
 *                                         y las propiedades en el portal con su fecha de vencimiento
 *   POST /paquetes-publicacion/comprar  {paquete_id} → compra un paquete (el de 1 es la publicación individual)
 * Con pasarela real responde con "checkout_url"; en modo simulado el pago se aprueba de una vez (201).
 */
class PaquetesPublicacionController extends Controller
{
    public function index(Request $request, PaquetesPublicacionService $servicio, PagoService $pagos): JsonResponse
    {
        $uid = (int) $request->user()->id;
        $ahora = now();

        return response()->json([
            'simulado' => $pagos->simulado(),
            'pasarela' => $pagos->simulado() ? null : $pagos->nombrePasarela(),
            // Lo que la cuenta tiene en el portal y cuándo se elimina cada una
            'publicaciones' => Propiedad::where('user_id', $uid)->whereIn('estado', ['publicada', 'pausada'])
                ->orderByRaw('publicada_hasta IS NULL')->orderBy('publicada_hasta')->orderBy('id')
                ->get(['id', 'tipo', 'barrio', 'ciudad', 'operacion', 'estado', 'publicada_hasta', 'es_gratis'])
                ->map(fn (Propiedad $p) => [
                    'id' => $p->id,
                    'titulo' => ucfirst((string) $p->tipo) . ' en ' . $p->barrio,
                    'ciudad' => $p->ciudad,
                    'operacion' => $p->operacion,
                    'estado' => $p->estado,
                    'es_gratis' => (bool) $p->es_gratis,
                    'publicada_hasta' => $p->publicada_hasta ? Carbon::parse($p->publicada_hasta)->toIso8601String() : null,
                    'dias_restantes' => $p->publicada_hasta
                        ? max(0, (int) ceil($ahora->diffInMinutes(Carbon::parse($p->publicada_hasta), false) / 1440))
                        : null,
                ])->all(),
            'paquetes' => PaquetePublicacion::where('activo', true)->orderBy('orden')->orderBy('cantidad')->get()
                ->map(fn ($p) => [
                    'id' => $p->id, 'nombre' => $p->nombre, 'cantidad' => $p->cantidad,
                    'dias' => $p->dias, 'precio' => (int) $p->precio,
                ])->all(),
            'gratis_disponibles' => $servicio->gratisDisponibles($uid),
            'dias_gratis' => PaquetesPublicacionService::DIAS_GRATIS,
            'cupos_disponibles' => $servicio->cuposDisponibles($uid),
            'compras' => CompraPaquete::where('user_id', $uid)->orderByDesc('id')->limit(30)->get()
                ->map(fn ($c) => [
                    'id' => $c->id, 'nombre' => $c->nombre, 'cantidad' => $c->cantidad, 'usadas' => $c->usadas,
                    'restantes' => $c->restantes(), 'dias' => $c->dias, 'precio' => (int) $c->precio,
                    'comprado_en' => $c->created_at,
                ])->all(),
        ]);
    }

    public function comprar(Request $request, PagoService $pagos, PaquetesPublicacionService $servicio): JsonResponse
    {
        $datos = $request->validate(['paquete_id' => ['required', 'integer']], [
            'paquete_id.required' => 'Elige un paquete.',
        ]);
        $paquete = PaquetePublicacion::where('activo', true)->find($datos['paquete_id']);
        if (! $paquete) {
            throw ValidationException::withMessages(['paquete_id' => 'Ese paquete ya no está disponible.']);
        }

        $resultado = $pagos->iniciarPaquetePublicacion($request->user(), $paquete);
        if (! $pagos->simulado()) {
            return response()->json([
                'message' => 'Te llevamos a ' . $pagos->nombrePasarela() . ' para hacer el pago.',
                'checkout_url' => $resultado['url'],
                'referencia' => $resultado['pago']->referencia,
            ]);
        }

        return response()->json([
            'message' => 'Paquete comprado (pago simulado): ya puedes publicar ' . $paquete->cantidad
                . ' propiedad' . ($paquete->cantidad === 1 ? '' : 'es') . ', cada una por ' . $paquete->dias . ' días.',
            'checkout_url' => null,
            'cupos_disponibles' => $servicio->cuposDisponibles((int) $request->user()->id),
        ], 201);
    }
}
