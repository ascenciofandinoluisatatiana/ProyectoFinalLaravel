<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompraPaquete;
use App\Models\Movimiento;
use App\Models\PaquetePublicacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paquetes de publicación que ofrece el portal (el administrador los edita a su gusto):
 *   GET    /membresias/paquetes-publicacion        → todos (activos o no)
 *   POST   /membresias/paquetes-publicacion        → crear uno nuevo (nombre, cantidad, días, precio)
 *   PUT    /membresias/paquetes-publicacion/{id}   → cambiar nombre, cantidad, días, precio, orden o activarlo / desactivarlo
 *   DELETE /membresias/paquetes-publicacion/{id}   → borrarlo (lo ya comprado no cambia: cada compra guarda su copia)
 *   GET    /membresias/paquetes-publicacion/compras?rol=&page=  → quién compró qué y cuántas publicaciones le quedan
 */
class PaquetePublicacionController extends Controller
{
    private const POR_PAGINA = 10;

    public function index(): JsonResponse
    {
        return response()->json(['paquetes' => $this->lista()]);
    }

    public function compras(Request $request): JsonResponse
    {
        $rol = $request->query('rol');

        $pagina = CompraPaquete::with('usuario.role')->orderByDesc('id')
            ->when(in_array($rol, ['vendedor', 'inmobiliaria'], true),
                fn ($q) => $q->whereHas('usuario.role', fn ($r) => $r->where('nombre', $rol)))
            ->paginate(self::POR_PAGINA)
            ->through(fn (CompraPaquete $c) => [
                'id' => $c->id,
                'usuario' => $c->usuario?->name ?? 'Usuario eliminado',
                'correo' => $c->usuario?->email,
                'rol' => $c->usuario?->role?->nombre,
                'paquete' => $c->nombre,
                'cantidad' => $c->cantidad,
                'usadas' => $c->usadas,
                'restantes' => $c->restantes(),
                'dias' => $c->dias,
                'precio' => (int) $c->precio,
                'referencia' => $c->pago_referencia,
                'comprado' => optional($c->created_at)->toDateString(),
            ]);

        return response()->json([
            'datos' => $pagina->items(),
            'total' => $pagina->total(),
            'desde' => $pagina->firstItem() ?? 0,
            'hasta' => $pagina->lastItem() ?? 0,
            'pagina_actual' => $pagina->currentPage(),
            'ultima_pagina' => $pagina->lastPage(),
        ]);
    }

    public function crear(Request $request): JsonResponse
    {
        $datos = $this->validar($request);
        // Sin orden: el nuevo queda al final de la lista
        $paquete = PaquetePublicacion::create($datos + [
            'activo' => $datos['activo'] ?? true,
            'orden' => $datos['orden'] ?? ((int) PaquetePublicacion::max('orden') + 1),
        ]);
        Movimiento::registrar($request->user(), 'paquete_publicacion', 'Paquete creado: ' . $this->texto($paquete));

        return response()->json(['mensaje' => 'Paquete creado: ' . $paquete->nombre . '.', 'paquetes' => $this->lista()], 201);
    }

    public function actualizar(Request $request, int $id): JsonResponse
    {
        $paquete = PaquetePublicacion::findOrFail($id);
        $antes = $this->texto($paquete);
        $paquete->update($this->validar($request, $id));
        Movimiento::registrar($request->user(), 'paquete_publicacion', 'Paquete editado: ' . $antes . ' → ' . $this->texto($paquete->fresh()));

        return response()->json(['mensaje' => 'Paquete actualizado: ' . $paquete->nombre . '.', 'paquetes' => $this->lista()]);
    }

    public function eliminar(Request $request, int $id): JsonResponse
    {
        $paquete = PaquetePublicacion::findOrFail($id);
        $texto = $this->texto($paquete);
        $paquete->delete();
        Movimiento::registrar($request->user(), 'paquete_publicacion', 'Paquete borrado: ' . $texto);

        return response()->json(['mensaje' => 'Paquete borrado.', 'paquetes' => $this->lista()]);
    }

    private function validar(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:60'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:1000', Rule::unique('paquetes_publicacion', 'cantidad')->ignore($id)],
            'dias' => ['required', 'integer', 'min:1', 'max:365'],
            'precio' => ['required', 'integer', 'min:1000', 'max:100000000'],
            'activo' => ['sometimes', 'boolean'],
            'orden' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ], [
            'nombre.required' => 'Escribe el nombre del paquete.',
            'cantidad.required' => 'Escribe cuántas propiedades incluye.',
            'cantidad.unique' => 'Ya existe un paquete con esa cantidad de propiedades.',
            'cantidad.min' => 'Debe incluir al menos 1 propiedad.',
            'dias.required' => 'Escribe cuántos días dura cada propiedad.',
            'precio.required' => 'Escribe el precio del paquete.',
            'precio.integer' => 'El precio debe ser un número entero en pesos.',
            'precio.min' => 'El precio mínimo es $1.000 COP.',
            'precio.max' => 'El precio es demasiado alto.',
        ]);
    }

    private function texto(PaquetePublicacion $p): string
    {
        return $p->nombre . ' (' . $p->cantidad . ' propiedad(es), ' . $p->dias . ' días, $' . (int) $p->precio . ($p->activo ? '' : ', inactivo') . ')';
    }

    private function lista(): array
    {
        return PaquetePublicacion::orderBy('orden')->orderBy('cantidad')->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'nombre' => $p->nombre, 'cantidad' => $p->cantidad, 'dias' => $p->dias,
                'precio' => (int) $p->precio, 'activo' => (bool) $p->activo, 'orden' => $p->orden,
            ])->all();
    }
}
