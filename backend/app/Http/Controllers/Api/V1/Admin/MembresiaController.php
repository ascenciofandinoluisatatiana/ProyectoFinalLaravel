<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Membresia;
use App\Models\OfertaPaquete;
use App\Models\OfertaVendedor;
use App\Models\PaqueteMembresia;
use App\Models\Movimiento;
use App\Models\PlanMembresia;
use App\Services\Publicaciones\LimiteGratisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Membresías vistas por el administrador (RF-048, RF-056/057, RF-060).
 *   GET  /membresias                 → cifras, planes y lista paginada
 *   PUT  /membresias/planes/{plan}   → cambiar el precio de un plan
 *   POST /membresias/{id}/cancelar   → cancelar una membresía (ajuste manual)
 *   GET    /membresias/paquetes      → paquetes que se ofrecen a las inmobiliarias
 *   POST   /membresias/paquetes      → crear un paquete
 *   PUT    /membresias/paquetes/{id} → editar o activar/desactivar un paquete
 *   DELETE /membresias/paquetes/{id} → borrar un paquete
 *   GET    /membresias/vendedor      → paquetes (planes) que se ofrecen a los vendedores
 *   POST   /membresias/vendedor      → crear un paquete de vendedor
 *   PUT    /membresias/vendedor/{id} → editar o activar/desactivar
 *   DELETE /membresias/vendedor/{id} → borrar
 *   GET    /membresias/compras-paquetes → compras de paquetes de las inmobiliarias (historial)
 */
class MembresiaController extends Controller
{
    private const ZONA = 'America/Bogota';
    private const DIAS_POR_VENCER = 7;
    private const POR_PAGINA = 10;

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:vigente,por_vencer,vencida,cancelada'],
            'plan' => ['nullable', 'in:semanal,quincenal,mensual'],
            'rol' => ['nullable', 'in:vendedor,inmobiliaria'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'monto_min' => ['nullable', 'numeric', 'min:0'],
            'monto_max' => ['nullable', 'numeric', 'min:0'],
        ]);

        $hoy = Carbon::now(self::ZONA)->startOfDay();
        $limite = $hoy->copy()->addDays(self::DIAS_POR_VENCER);

        $consulta = Membresia::with('usuario.role')->orderByDesc('created_at')->orderByDesc('id');

        if (! empty($filtros['plan'])) {
            $consulta->where('plan', $filtros['plan']);
        }

        // Solo las cuentas de un rol (pestaña "Paquetes de vendedor" del panel)
        if (! empty($filtros['rol'])) {
            $consulta->whereHas('usuario.role', fn ($r) => $r->where('nombre', $filtros['rol']));
        }

        // Si las fechas vienen al revés, se invierten
        if (! empty($filtros['desde']) && ! empty($filtros['hasta']) && $filtros['desde'] > $filtros['hasta']) {
            [$filtros['desde'], $filtros['hasta']] = [$filtros['hasta'], $filtros['desde']];
        }

        // Fecha del pago (día completo, en hora de Colombia)
        if (! empty($filtros['desde'])) {
            $consulta->where('created_at', '>=',
                Carbon::parse($filtros['desde'], self::ZONA)->startOfDay()->setTimezone(config('app.timezone')));
        }
        if (! empty($filtros['hasta'])) {
            $consulta->where('created_at', '<=',
                Carbon::parse($filtros['hasta'], self::ZONA)->endOfDay()->setTimezone(config('app.timezone')));
        }

        // Monto pagado
        if (isset($filtros['monto_min'])) {
            $consulta->where('precio', '>=', $filtros['monto_min']);
        }
        if (isset($filtros['monto_max'])) {
            $consulta->where('precio', '<=', $filtros['monto_max']);
        }

        match ($filtros['estado'] ?? null) {
            'vigente' => $consulta->where('estado', 'activa')->whereDate('fecha_fin', '>=', $hoy->toDateString()),
            'por_vencer' => $consulta->where('estado', 'activa')
                ->whereDate('fecha_fin', '>=', $hoy->toDateString())
                ->whereDate('fecha_fin', '<=', $limite->toDateString()),
            'vencida' => $consulta->where('estado', 'activa')->whereDate('fecha_fin', '<', $hoy->toDateString()),
            'cancelada' => $consulta->where('estado', 'cancelada'),
            default => null,
        };

        if (! empty($filtros['q'])) {
            $texto = '%' . mb_strtolower($filtros['q']) . '%';
            $consulta->whereHas('usuario', fn ($u) => $u
                ->whereRaw('LOWER(name) LIKE ?', [$texto])
                ->orWhereRaw('LOWER(email) LIKE ?', [$texto]));
        }

        $pagina = $consulta->paginate(self::POR_PAGINA)
            ->through(fn (Membresia $m) => $this->formato($m, $hoy));

        return response()->json([
            'resumen' => $this->resumen($hoy, $limite),
            'planes' => $this->planes(),
            'datos' => $pagina->items(),
            'total' => $pagina->total(),
            'desde' => $pagina->firstItem() ?? 0,
            'hasta' => $pagina->lastItem() ?? 0,
            'pagina_actual' => $pagina->currentPage(),
            'ultima_pagina' => $pagina->lastPage(),
        ]);
    }

    /** PUT /membresias/planes/{plan} { precio } — el cambio no afecta pagos ya hechos (RF-058). */
    /** GET /membresias/gratis → publicaciones gratis que reciben las cuentas nuevas */
    public function gratis(): JsonResponse
    {
        return response()->json(['nuevas' => LimiteGratisService::valorNuevas()]);
    }

    /** PUT /membresias/gratis { nuevas } → solo cambia lo que reciben las cuentas NUEVAS (las existentes no se tocan) */
    public function actualizarGratis(Request $request): JsonResponse
    {
        $datos = $request->validate(['nuevas' => ['required', 'integer', 'between:0,5']], [
            'nuevas.required' => 'Escribe cuántas publicaciones gratis.',
            'nuevas.integer' => 'Escribe un número entero.',
            'nuevas.between' => 'Debe estar entre 0 y 5.',
        ]);

        $antes = LimiteGratisService::valorNuevas();
        $nuevo = (int) $datos['nuevas'];
        LimiteGratisService::fijarNuevas($nuevo);

        if ($antes !== $nuevo) {
            Movimiento::registrar($request->user(), 'gratis_nuevas', 'Cuentas nuevas: de ' . $antes . ' a ' . $nuevo . ' publicaciones gratis');
        }

        return response()->json([
            'mensaje' => $antes === $nuevo
                ? 'Ya estaba en ' . $nuevo . '. No hubo cambios.'
                : 'Listo: las cuentas nuevas tendrán ' . $nuevo . ($nuevo === 1 ? ' publicación gratis.' : ' publicaciones gratis.') . ' Las cuentas que ya existen no cambian.',
            'nuevas' => $nuevo,
        ]);
    }

    /** POST /membresias/{membresia}/cancelar */
    public function cancelar(Request $request, Membresia $membresia): JsonResponse
    {
        if ($membresia->estado !== 'activa') {
            return response()->json(['message' => 'Esta membresía ya no está activa.'], 422);
        }

        $membresia->estado = 'cancelada';
        $membresia->save();

        Log::info('Membresía cancelada por el administrador', [
            'admin_id' => $request->user()->id,
            'membresia_id' => $membresia->id,
            'usuario_id' => $membresia->user_id,
            'ip' => $request->ip(),
        ]);

        return response()->json(['mensaje' => 'Membresía cancelada.']);
    }

    /* ---------------------------------------------------------- */
    /* Paquetes de publicaciones para inmobiliarias                */
    /* ---------------------------------------------------------- */

    /* ---------------------------------------------------------- */
    /* Paquetes (planes) para vendedores                           */
    /* ---------------------------------------------------------- */

    /** GET /membresias/compras-paquetes?page= — historial de paquetes comprados por las inmobiliarias. */
    public function comprasPaquetes(Request $request): JsonResponse
    {
        $hoy = Carbon::now(self::ZONA)->startOfDay();
        $rol = $request->query('rol');

        $pagina = PaqueteMembresia::with('usuario')->orderByDesc('created_at')->orderByDesc('id')
            ->when(in_array($rol, ['vendedor', 'inmobiliaria'], true),
                fn ($q) => $q->whereHas('usuario.role', fn ($r) => $r->where('nombre', $rol)))
            ->paginate(self::POR_PAGINA)
            ->through(function (PaqueteMembresia $p) use ($hoy) {
                $fin = Carbon::parse($p->fecha_fin->toDateString(), self::ZONA)->startOfDay();
                $dias = (int) $hoy->diffInDays($fin, false);
                $estado = match (true) {
                    $dias < 0 => 'vencido',
                    $dias <= self::DIAS_POR_VENCER => 'por_vencer',
                    default => 'vigente',
                };

                return [
                    'id' => $p->id,
                    'usuario' => $p->usuario?->name ?? 'Usuario eliminado',
                    'correo' => $p->usuario?->email,
                    'paquete' => $p->nombreVisible(),
                    'plan' => Membresia::NOMBRES_PLAN[$p->planPortal()] ?? $p->planPortal(),
                    'zona' => OfertaVendedor::ZONAS[$p->planPortal()] ?? null,
                    'cupos' => $p->cupos,
                    'usados' => $p->membresiasActivas()->count(),
                    'precio' => (float) $p->precio,
                    'referencia' => $p->referencia_pago,
                    'estado' => $estado,
                    'dias_restantes' => $dias,
                    'fecha_inicio' => $p->fecha_inicio->toDateString(),
                    'fecha_fin' => $p->fecha_fin->toDateString(),
                    'creada' => optional($p->created_at)->toIso8601String(),
                ];
            });

        return response()->json([
            'datos' => $pagina->items(),
            'total' => $pagina->total(),
            'desde' => $pagina->firstItem() ?? 0,
            'hasta' => $pagina->lastItem() ?? 0,
            'pagina_actual' => $pagina->currentPage(),
            'ultima_pagina' => $pagina->lastPage(),
        ]);
    }

    /* ---------------------------------------------------------- */

    private function planes(): array
    {
        return PlanMembresia::orderBy('dias')->get()->map(fn (PlanMembresia $p) => [
            'plan' => $p->plan,
            'nombre' => $p->nombre,
            'dias' => $p->dias,
            'precio' => (float) $p->precio,
            'activas' => Membresia::where('plan', $p->plan)->where('estado', 'activa')
                ->whereDate('fecha_fin', '>=', Carbon::now(self::ZONA)->toDateString())->count(),
        ])->all();
    }

    /** Cuentas (no filas) con membresía vigente, por vencer o vencida, e ingresos. */
    private function resumen(Carbon $hoy, Carbon $limite): array
    {
        $hoyTxt = $hoy->toDateString();
        $limiteTxt = $limite->toDateString();

        $conVigente = Membresia::where('estado', 'activa')->whereDate('fecha_fin', '>=', $hoyTxt)->select('user_id');
        $conLargaVigencia = Membresia::where('estado', 'activa')->whereDate('fecha_fin', '>', $limiteTxt)->select('user_id');

        $vigentes = Membresia::where('estado', 'activa')->whereDate('fecha_fin', '>=', $hoyTxt)
            ->distinct()->count('user_id');

        $porVencer = Membresia::where('estado', 'activa')
            ->whereDate('fecha_fin', '>=', $hoyTxt)->whereDate('fecha_fin', '<=', $limiteTxt)
            ->whereNotIn('user_id', $conLargaVigencia)
            ->distinct()->count('user_id');

        $vencidas = Membresia::where('estado', 'activa')->whereDate('fecha_fin', '<', $hoyTxt)
            ->whereNotIn('user_id', $conVigente)
            ->distinct()->count('user_id');

        $inicioMes = $hoy->copy()->startOfMonth();

        return [
            'vigentes' => $vigentes,
            'por_vencer' => $porVencer,
            'vencidas' => $vencidas,
            // Lo que pagan por los paquetes se cuenta aquí (las publicaciones de un paquete tienen precio 0)
            'ingresos_mes' => (float) Membresia::where('estado', '!=', 'cancelada')
                ->where('created_at', '>=', $inicioMes)->sum('precio')
                + (float) PaqueteMembresia::where('created_at', '>=', $inicioMes)->sum('precio'),
            'ingresos_total' => (float) Membresia::where('estado', '!=', 'cancelada')->sum('precio')
                + (float) PaqueteMembresia::sum('precio'),
        ];
    }

    private function formato(Membresia $m, Carbon $hoy): array
    {
        $fin = Carbon::parse($m->fecha_fin->toDateString(), self::ZONA)->startOfDay();
        $dias = (int) $hoy->diffInDays($fin, false);

        $estado = match (true) {
            $m->estado === 'cancelada' => 'cancelada',
            $dias < 0 => 'vencida',
            $dias <= self::DIAS_POR_VENCER => 'por_vencer',
            default => 'vigente',
        };

        return [
            'id' => $m->id,
            'usuario' => $m->usuario?->name ?? 'Usuario eliminado',
            'correo' => $m->usuario?->email,
            'rol' => $m->usuario?->role?->nombre,
            'plan' => $m->plan,
            'nombre_plan' => Membresia::NOMBRES_PLAN[$m->plan] ?? $m->plan,
            'precio' => (float) $m->precio,
            'estado' => $estado,
            'dias_restantes' => $dias,
            'fecha_inicio' => $m->fecha_inicio->toDateString(),
            'fecha_fin' => $m->fecha_fin->toDateString(),
            'referencia' => $m->referencia_pago,
            'creada' => optional($m->created_at)->toIso8601String(),
        ];
    }
}
