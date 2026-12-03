<?php

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VerificacionController as AdminVerificacionController;
use App\Http\Controllers\Api\V1\Admin\CuentaController;
use App\Http\Controllers\Api\V1\Admin\MembresiaController as AdminMembresiaController;
use App\Http\Controllers\Api\V1\Admin\PlanPublicacionController as AdminPlanPublicacionController;
use App\Http\Controllers\Api\V1\PlanesPublicacionController;
use App\Http\Controllers\Api\V1\Admin\MovimientoController as AdminMovimientoController;
use App\Http\Controllers\Api\V1\Admin\ResumenController;
use App\Http\Controllers\Api\V1\Admin\SesionController as AdminSesionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\RecuperarClaveController;
use App\Http\Controllers\Api\V1\Agente\ContactoController as AgenteContactoController;
use App\Http\Controllers\Api\V1\Agente\PanelController as AgentePanelController;
use App\Http\Controllers\Api\V1\Agente\PerfilController as AgentePerfilController;
use App\Http\Controllers\Api\V1\Agente\SesionController as AgenteSesionController;
use App\Http\Controllers\Api\V1\Agente\VisitaController as AgenteVisitaController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Inmobiliaria\AgenteController as InmobiliariaAgenteController;
use App\Http\Controllers\Api\V1\Inmobiliaria\ContactoController as InmobiliariaContactoController;
use App\Http\Controllers\Api\V1\Inmobiliaria\MembresiaController as InmobiliariaMembresiaController;
use App\Http\Controllers\Api\V1\Inmobiliaria\PerfilController as InmobiliariaPerfilController;
use App\Http\Controllers\Api\V1\Inmobiliaria\PropiedadController as InmobiliariaPropiedadController;
use App\Http\Controllers\Api\V1\Inmobiliaria\ResumenController as InmobiliariaResumenController;
use App\Http\Controllers\Api\V1\Inmobiliaria\VisitaController as InmobiliariaVisitaController;
use App\Http\Controllers\Api\V1\Inmobiliaria\SesionController as InmobiliariaSesionController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\CalificacionVendedorController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\PublicPropiedadController;
use App\Http\Controllers\Api\V1\UbicacionController;
use App\Http\Controllers\Api\V1\Vendedor\PropiedadController as VendedorPropiedadController;
use App\Http\Controllers\Api\V1\Vendedor\SesionController as VendedorSesionController;
use App\Http\Controllers\Api\V1\GeocodificarController;
use App\Http\Controllers\Api\V1\Vendedor\PerfilController as VendedorPerfilController;
use App\Http\Controllers\Api\V1\PagoController;
use App\Http\Controllers\Api\V1\Inmobiliaria\ComisionController as InmobiliariaComisionController;
use App\Http\Controllers\Api\V1\Agente\ComisionController as AgenteComisionController;
use App\Http\Controllers\Api\V1\Agente\NotificacionController as AgenteNotificacionController;
use App\Http\Controllers\Api\V1\Agente\VentaController as AgenteVentaController;
use App\Http\Controllers\Api\V1\Inmobiliaria\NotificacionController as InmobiliariaNotificacionController;
use App\Http\Controllers\Api\V1\Inmobiliaria\VentaController as InmobiliariaVentaController;
use App\Http\Controllers\Api\V1\Admin\ReporteController;
use App\Http\Controllers\Api\V1\CorreoPrincipalController;
use App\Http\Controllers\Api\V1\CorreoRespaldoController;
use App\Http\Controllers\Api\V1\RecuperarCorreoController;
use App\Http\Controllers\Api\V1\Vendedor\MembresiaController as VendedorMembresiaController;
use App\Http\Controllers\Api\V1\Vendedor\NotificacionController as VendedorNotificacionController;

/*
|--------------------------------------------------------------------------
| API v1  →  /api/v1/...
|--------------------------------------------------------------------------
| Laravel ya agrega el prefijo "api"; aquí solo añadimos "v1".
*/

Route::prefix('v1')->group(function () {
    // Estado del sistema: comprueba PostgreSQL y Redis.
    Route::get('/health', HealthController::class);

    // Inicio de sesión
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');

    // Registro de cuentas nuevas (rol vendedor)
    Route::post('/registro', [AuthController::class, 'register'])->middleware('throttle:10,1');

    // Consulta pública del estado de una cuenta (para la pantalla de espera).
    // Solo devuelve el estado (pendiente/activo/inactivo), nunca datos sensibles.
    Route::get('/estado-cuenta', [AuthController::class, 'estadoCuenta'])->middleware('throttle:30,1');

    // Recuperar contraseña por correo (todos los roles)
    Route::post('/recuperar-clave', [RecuperarClaveController::class, 'solicitar'])->middleware('throttle:5,1');
    Route::get('/restablecer-clave/verificar', [RecuperarClaveController::class, 'verificar'])->middleware('throttle:30,1');
    Route::post('/restablecer-clave', [RecuperarClaveController::class, 'restablecer'])->middleware('throttle:10,1');
    Route::get('/recuperar-clave/estado', [RecuperarClaveController::class, 'estado'])->middleware('throttle:30,1');

    // "¿Olvidaste tu correo?" y cambio de correo sin poder entrar (todo parte del correo de respaldo)
    Route::post('/olvide-correo', [RecuperarCorreoController::class, 'olvide'])->middleware('throttle:5,1');
    Route::post('/recuperar-correo/solicitar', [RecuperarCorreoController::class, 'solicitar'])->middleware('throttle:5,1');
    Route::post('/recuperar-correo/verificar', [RecuperarCorreoController::class, 'verificar'])->middleware('throttle:10,1');
    Route::post('/recuperar-correo/nuevo', [RecuperarCorreoController::class, 'nuevo'])->middleware('throttle:10,1');
    Route::post('/recuperar-correo/confirmar', [RecuperarCorreoController::class, 'confirmar'])->middleware('throttle:10,1');
});

/*
|--------------------------------------------------------------------------
| API del panel de administración  →  /api/v1/admin/...
|--------------------------------------------------------------------------
| Devuelve solo JSON; las pantallas viven en el frontend.
| Por ahora la identidad sale de la sesión del login actual (grupo "web");
| "admin.api" exige sesión iniciada y rol administrador (401 / 403 en JSON).
| Cuando se agreguen tokens, el cambio se limita a este grupo.
*/
// Login del panel de admin desde el frontend estatico
Route::prefix('v1/admin')->middleware('web')->group(function () {
    Route::get('csrf', [AdminSesionController::class, 'csrf']);
    Route::post('sesion', [AdminSesionController::class, 'entrar'])->middleware('throttle:10,1');
    Route::post('sesion/codigo', [AdminSesionController::class, 'verificarCodigo'])->middleware('throttle:10,1');
    Route::post('sesion/codigo/reenviar', [AdminSesionController::class, 'reenviarCodigo'])->middleware('throttle:3,1');
});
Route::prefix('v1/admin')->middleware(['web', 'admin.api'])->group(function () {
    // Reportes y Métricas (Fase 16 & RF-057 / RF-104)
    Route::get('reportes/resumen', [ReporteController::class, 'resumenGlobal']);
    Route::get('reportes/visitas', [ReporteController::class, 'visitasPorPaisEIdioma']);
    Route::get('reportes/transacciones', [ReporteController::class, 'transacciones']);
    Route::get('reportes/exportar/transacciones', [ReporteController::class, 'exportarTransaccionesCsv']);
    Route::get('reportes/exportar/inmuebles', [ReporteController::class, 'exportarPublicacionesCsv']);


    // Cuenta del administrador, menú y listas para formularios
    Route::get('yo', [CuentaController::class, 'yo']);
    Route::get('menu', [CuentaController::class, 'menu']);
    Route::get('catalogos', [CuentaController::class, 'catalogos']);
    Route::post('clave', [CuentaController::class, 'cambiarClave']);
    Route::get('mis-accesos', [\App\Http\Controllers\Api\V1\Admin\MisAccesosController::class, 'index']);
    Route::get('perfil', [CuentaController::class, 'perfil']);
    Route::put('perfil', [CuentaController::class, 'actualizarPerfil']);
    Route::post('perfil/avatar', [CuentaController::class, 'actualizarAvatar']);
    Route::get('cuenta/respaldo', [CorreoRespaldoController::class, 'ver']);
    Route::post('cuenta/respaldo', [CorreoRespaldoController::class, 'guardar'])->middleware('throttle:6,1');
    Route::post('cuenta/correo/solicitar', [CorreoPrincipalController::class, 'solicitar'])->middleware('throttle:5,1');
    Route::post('cuenta/correo/confirmar', [CorreoPrincipalController::class, 'confirmar'])->middleware('throttle:10,1');
    Route::post('logout', [CuentaController::class, 'salir']);

    // Panel principal: cifras y gráficas del dashboard
    Route::get('resumen', ResumenController::class);

    // Membresías: cifras, planes y precios, lista de pagos y cancelación
    Route::get('membresias', [AdminMembresiaController::class, 'index']);
    Route::get('membresias/gratis', [AdminMembresiaController::class, 'gratis']);
    Route::put('membresias/gratis', [AdminMembresiaController::class, 'actualizarGratis']);
    Route::put('membresias/planes/{plan}', [AdminMembresiaController::class, 'actualizarPlan']);
    Route::get('membresias/planes-publicacion', [AdminPlanPublicacionController::class, 'index']);
    Route::put('membresias/planes-publicacion/{id}', [AdminPlanPublicacionController::class, 'actualizar'])->whereNumber('id');
    Route::post('membresias/{membresia}/cancelar', [AdminMembresiaController::class, 'cancelar'])->whereNumber('membresia');
    Route::get('membresias/paquetes', [AdminMembresiaController::class, 'paquetes']);
    Route::post('membresias/paquetes', [AdminMembresiaController::class, 'crearPaquete']);
    Route::put('membresias/paquetes/{id}', [AdminMembresiaController::class, 'actualizarPaquete'])->whereNumber('id');
    Route::delete('membresias/paquetes/{id}', [AdminMembresiaController::class, 'eliminarPaquete'])->whereNumber('id');
    Route::get('membresias/vendedor', [AdminMembresiaController::class, 'vendedores']);
    Route::post('membresias/vendedor', [AdminMembresiaController::class, 'crearVendedor']);
    Route::put('membresias/vendedor/{id}', [AdminMembresiaController::class, 'actualizarVendedor'])->whereNumber('id');
    Route::delete('membresias/vendedor/{id}', [AdminMembresiaController::class, 'eliminarVendedor'])->whereNumber('id');
    Route::get('membresias/compras-paquetes', [AdminMembresiaController::class, 'comprasPaquetes']);

    // Gestión de usuarios
    Route::get('usuarios', [AdminUserController::class, 'index']);
    Route::post('usuarios', [AdminUserController::class, 'store']);
    Route::put('usuarios/{usuario}', [AdminUserController::class, 'update']);
    Route::delete('usuarios/{usuario}', [AdminUserController::class, 'destroy']);
    Route::post('usuarios/{usuario}/enlace-clave', [AdminUserController::class, 'enviarEnlaceClave'])->middleware('throttle:20,1');

    // Movimientos: seguridad (eventos_seguridad) y acciones de inmobiliarias, agentes y vendedores
    Route::get('movimientos', [AdminMovimientoController::class, 'index']);
    // Campana del administrador: ver todas (con filtros) y marcar como leídas
    Route::get('notificaciones', [\App\Http\Controllers\Api\V1\Admin\NotificacionController::class, 'index']);
    Route::post('notificaciones/leidas', [\App\Http\Controllers\Api\V1\Admin\NotificacionController::class, 'leidas']);
    Route::get('invitados', [\App\Http\Controllers\Api\V1\Admin\InvitadoController::class, 'index']);
    Route::get('invitados/contactos', [\App\Http\Controllers\Api\V1\Admin\InvitadoController::class, 'contactos']);
    Route::get('invitados/{id}', [\App\Http\Controllers\Api\V1\Admin\InvitadoController::class, 'show'])->whereNumber('id');

    // Verificación de cuentas pendientes
    Route::get('verificaciones', [AdminVerificacionController::class, 'index']);
    Route::get('verificaciones/historial', [AdminVerificacionController::class, 'historial']);
    Route::post('verificaciones/{usuario}/aprobar', [AdminVerificacionController::class, 'aprobar']);
    Route::post('verificaciones/{usuario}/rechazar', [AdminVerificacionController::class, 'rechazar']);
});

Route::prefix('v1/public')->group(function () {
    Route::get('propiedades', [PublicPropiedadController::class, 'index']);
    Route::get('ubicaciones', [UbicacionController::class, 'index']);
    Route::get('geocodificar', GeocodificarController::class)->middleware('throttle:30,1');
    Route::get('propiedades/{id}', [PublicPropiedadController::class, 'show']);
    Route::post('leads', [LeadController::class, 'store'])->middleware('throttle:10,1');
    Route::post('actividad', [\App\Http\Controllers\Api\V1\ActividadInvitadoController::class, 'store'])->middleware('throttle:120,1');

    // Calificaciones y comentarios al vendedor / inmobiliaria (los ve y los deja cualquier visitante)
    Route::get('vendedores/{vendedor}/calificaciones', [CalificacionVendedorController::class, 'index'])
        ->whereNumber('vendedor')->middleware('throttle:60,1');
    Route::post('vendedores/{vendedor}/calificaciones', [CalificacionVendedorController::class, 'store'])
        ->whereNumber('vendedor')->middleware('throttle:8,1');

    // Pagos con PayU o Wompi (resultado del pago y formulario para ir a PayU)
    Route::get('pagos/estado', [PagoController::class, 'estado'])->middleware('throttle:30,1');
    Route::get('pagos/payu/formulario', [PagoController::class, 'formularioPayu'])->middleware('throttle:30,1');
});

// Confirmación de PayU: avisa el resultado del pago (confirmationUrl, servidor a servidor)
Route::post('v1/pagos/payu/confirmacion', [PagoController::class, 'confirmacionPayu'])->middleware('throttle:60,1');

// Webhook de Wompi: avisa cuando una transacción cambia de estado (configurar en comercios.wompi.co)
Route::post('v1/pagos/wompi/eventos', [PagoController::class, 'eventos'])->middleware('throttle:60,1');




/*
|--------------------------------------------------------------------------
| API del panel de la inmobiliaria  →  /api/v1/inmobiliaria/...
|--------------------------------------------------------------------------
| Igual que el panel de administración: sesión web de Laravel (grupo "web").
| "inmobiliaria.api" exige sesión iniciada y rol inmobiliaria (401 / 403 en JSON).
*/
Route::prefix('v1/inmobiliaria')->middleware('web')->group(function () {
    // Inicio de sesión del panel (deja la cookie de sesión)
    Route::get('csrf', [InmobiliariaSesionController::class, 'csrf']);
    Route::post('sesion', [InmobiliariaSesionController::class, 'entrar'])->middleware('throttle:10,1');

    Route::middleware(['inmobiliaria.api', 'movimientos'])->group(function () {
        Route::get('yo', [InmobiliariaSesionController::class, 'yo']);
        Route::post('salir', [InmobiliariaSesionController::class, 'salir']);

        // Dashboard: cifras, gráfica, agentes, contactos y visitas
        Route::get('resumen', InmobiliariaResumenController::class);

        // Propiedades (POST también para editar: así se puede subir la foto)
        Route::get('propiedades', [InmobiliariaPropiedadController::class, 'index']);
        Route::post('propiedades', [InmobiliariaPropiedadController::class, 'store']);
        Route::post('propiedades/{id}', [InmobiliariaPropiedadController::class, 'update'])->whereNumber('id');
        Route::patch('propiedades/{id}/estado', [InmobiliariaPropiedadController::class, 'estado'])->whereNumber('id');
        Route::patch('propiedades/{id}/agente', [InmobiliariaPropiedadController::class, 'asignar'])->whereNumber('id');
        // Membresía por publicación: destaca solo esta propiedad en el portal
        Route::post('propiedades/{id}/destacar', [InmobiliariaMembresiaController::class, 'destacar'])->whereNumber('id');
        Route::post('propiedades/{id}/fotos', [InmobiliariaPropiedadController::class, 'agregarFoto'])->whereNumber('id');
        Route::delete('propiedades/{id}/fotos/{foto}', [InmobiliariaPropiedadController::class, 'quitarFoto'])->whereNumber(['id', 'foto']);
        Route::delete('propiedades/{id}', [InmobiliariaPropiedadController::class, 'destroy'])->whereNumber('id');

        // Agentes y equipo
        Route::get('agentes/movimientos', [\App\Http\Controllers\Api\V1\Inmobiliaria\MovimientoController::class, 'agentes']);
        Route::get('agentes', [InmobiliariaAgenteController::class, 'index']);
        Route::post('agentes', [InmobiliariaAgenteController::class, 'store']);
        Route::put('agentes/{id}', [InmobiliariaAgenteController::class, 'update'])->whereNumber('id');
        Route::patch('agentes/{id}/estado', [InmobiliariaAgenteController::class, 'estado'])->whereNumber('id');
        Route::post('agentes/{id}/clave', [InmobiliariaAgenteController::class, 'clave'])->whereNumber('id');

        // Contactos (leads) y visitas
        Route::get('contactos', [InmobiliariaContactoController::class, 'index']);
        Route::patch('contactos/{id}', [InmobiliariaContactoController::class, 'update'])->whereNumber('id');
        Route::get('contactos/{id}/movimientos', [\App\Http\Controllers\Api\V1\Inmobiliaria\MovimientoController::class, 'contacto'])->whereNumber('id');
        Route::get('visitas', [InmobiliariaVisitaController::class, 'index']);
        Route::post('visitas', [InmobiliariaVisitaController::class, 'store']);
        Route::patch('visitas/{id}', [InmobiliariaVisitaController::class, 'update'])->whereNumber('id');

        // Membresía (pago simulado hasta integrar PSE) y perfil de la empresa
        Route::get('membresia', [InmobiliariaMembresiaController::class, 'show']);
        Route::post('membresia', [InmobiliariaMembresiaController::class, 'contratar']);
        Route::get('planes-publicacion', [PlanesPublicacionController::class, 'planes']);
        Route::post('propiedades/{id}/publicar-normal', [PlanesPublicacionController::class, 'publicarNormal'])->whereNumber('id');
        Route::post('propiedades/{id}/posicionar', [PlanesPublicacionController::class, 'posicionar'])->whereNumber('id');

        // Paquete mensual de 10 publicaciones destacadas (elegidas libremente)
        Route::post('membresia/paquete', [InmobiliariaMembresiaController::class, 'comprarPaquete']);
        Route::post('membresia/paquete/publicaciones', [InmobiliariaMembresiaController::class, 'agregarAlPaquete']);
        Route::delete('membresia/paquete/publicaciones/{propiedad}', [InmobiliariaMembresiaController::class, 'quitarDelPaquete'])->whereNumber('propiedad');

        // Comisiones de los agentes (4 % al cerrar una venta o un arriendo)
        Route::get('comisiones', [InmobiliariaComisionController::class, 'index']);

        // Reporte de ventas (tabla y PDF), historial de pagos con filtros y notificaciones
        Route::get('ventas', [InmobiliariaVentaController::class, 'index']);
        Route::get('membresia/pagos', [InmobiliariaMembresiaController::class, 'pagos']);
        Route::get('notificaciones', [InmobiliariaNotificacionController::class, 'index']);
        Route::post('notificaciones/leidas', [InmobiliariaNotificacionController::class, 'leidas']);
        Route::get('notificaciones/historial', [InmobiliariaNotificacionController::class, 'historial']);
        Route::patch('comisiones/{id}', [InmobiliariaComisionController::class, 'update'])->whereNumber('id');
        Route::get('perfil', [InmobiliariaPerfilController::class, 'show']);
        Route::post('perfil', [InmobiliariaPerfilController::class, 'update']);
        Route::post('perfil/clave', [InmobiliariaPerfilController::class, 'cambiarClave']);
        Route::get('cuenta/respaldo', [CorreoRespaldoController::class, 'ver']);
        Route::post('cuenta/respaldo', [CorreoRespaldoController::class, 'guardar'])->middleware('throttle:6,1');
        Route::post('cuenta/correo/solicitar', [CorreoPrincipalController::class, 'solicitar'])->middleware('throttle:5,1');
        Route::post('cuenta/correo/confirmar', [CorreoPrincipalController::class, 'confirmar'])->middleware('throttle:10,1');
    });
});


Route::prefix('v1/vendedor')->middleware('web')->group(function () {
    Route::get('csrf', [VendedorSesionController::class, 'csrf']);
    Route::post('sesion', [VendedorSesionController::class, 'entrar'])->middleware('throttle:10,1');

    Route::middleware(['vendedor.api', 'movimientos'])->group(function () {
        Route::get('yo', [VendedorSesionController::class, 'yo']);
        Route::post('salir', [VendedorSesionController::class, 'salir']);
        Route::get('perfil', [VendedorPerfilController::class, 'show']);
        Route::put('perfil', [VendedorPerfilController::class, 'update']);
        Route::post('perfil/clave', [VendedorPerfilController::class, 'cambiarClave'])->middleware('throttle:5,1');
        Route::get('cuenta/respaldo', [CorreoRespaldoController::class, 'ver']);
        Route::post('cuenta/respaldo', [CorreoRespaldoController::class, 'guardar'])->middleware('throttle:6,1');
        Route::post('cuenta/correo/solicitar', [CorreoPrincipalController::class, 'solicitar'])->middleware('throttle:5,1');
        Route::post('cuenta/correo/confirmar', [CorreoPrincipalController::class, 'confirmar'])->middleware('throttle:10,1');
        Route::get('propiedades', [VendedorPropiedadController::class, 'index']);
        Route::post('propiedades', [VendedorPropiedadController::class, 'store']);
        Route::post('propiedades/{id}', [VendedorPropiedadController::class, 'update'])->whereNumber('id');
        Route::patch('propiedades/{id}/estado', [VendedorPropiedadController::class, 'estado'])->whereNumber('id');
        Route::post('propiedades/{id}/fotos', [VendedorPropiedadController::class, 'agregarFoto'])->whereNumber('id');
        Route::delete('propiedades/{id}/fotos/{foto}', [VendedorPropiedadController::class, 'quitarFoto'])->whereNumber(['id', 'foto']);
        Route::delete('propiedades/{id}', [VendedorPropiedadController::class, 'destroy'])->whereNumber('id');

        Route::get('contactos', [InmobiliariaContactoController::class, 'index']);
        Route::patch('contactos/{id}', [InmobiliariaContactoController::class, 'update'])->whereNumber('id');
        Route::get('visitas', [InmobiliariaVisitaController::class, 'index']);
        Route::post('visitas', [InmobiliariaVisitaController::class, 'store']);
        Route::patch('visitas/{id}', [InmobiliariaVisitaController::class, 'update'])->whereNumber('id');

        Route::get('membresia', [VendedorMembresiaController::class, 'show']);
        Route::post('membresia', [VendedorMembresiaController::class, 'contratar']);
        Route::get('planes-publicacion', [PlanesPublicacionController::class, 'planes']);
        Route::post('propiedades/{id}/publicar-normal', [PlanesPublicacionController::class, 'publicarNormal'])->whereNumber('id');
        Route::post('propiedades/{id}/posicionar', [PlanesPublicacionController::class, 'posicionar'])->whereNumber('id');
        Route::post('membresia/paquete/publicaciones', [VendedorMembresiaController::class, 'agregar']);
        Route::delete('membresia/paquete/publicaciones/{propiedad}', [VendedorMembresiaController::class, 'quitar'])->whereNumber('propiedad');
        
        Route::get('notificaciones', [VendedorNotificacionController::class, 'index']);
        Route::post('notificaciones/leidas', [VendedorNotificacionController::class, 'leidas']);

        Route::get('notificaciones/historial', [VendedorNotificacionController::class, 'historial']);
    });
});
/*
|--------------------------------------------------------------------------
| API del panel del agente  →  /api/v1/agente/...
|--------------------------------------------------------------------------
| El agente solo ve lo que su inmobiliaria le asignó. Misma sesión web.
*/
Route::prefix('v1/agente')->middleware('web')->group(function () {
    Route::get('csrf', [AgenteSesionController::class, 'csrf']);
    Route::post('sesion', [AgenteSesionController::class, 'entrar'])->middleware('throttle:10,1');

    Route::middleware(['agente.api', 'movimientos'])->group(function () {
        Route::get('yo', [AgenteSesionController::class, 'yo']);
        Route::post('salir', [AgenteSesionController::class, 'salir']);

        Route::get('resumen', [AgentePanelController::class, 'resumen']);
        Route::get('propiedades', [AgentePanelController::class, 'propiedades']);
        Route::get('comisiones', [AgenteComisionController::class, 'index']);
        Route::get('ventas', [AgenteVentaController::class, 'index']);
        Route::get('notificaciones', [AgenteNotificacionController::class, 'index']);
        Route::post('notificaciones/leidas', [AgenteNotificacionController::class, 'leidas']);
        Route::get('notificaciones/historial', [AgenteNotificacionController::class, 'historial']);

        Route::get('contactos', [AgenteContactoController::class, 'index']);
        Route::patch('contactos/{id}', [AgenteContactoController::class, 'update'])->whereNumber('id');
        Route::get('contactos/{id}/movimientos', [\App\Http\Controllers\Api\V1\Agente\ContactoMovimientoController::class, 'index'])->whereNumber('id');

        Route::get('visitas', [AgenteVisitaController::class, 'index']);
        Route::post('visitas', [AgenteVisitaController::class, 'store']);
        Route::patch('visitas/{id}', [AgenteVisitaController::class, 'update'])->whereNumber('id');

        Route::put('perfil', [AgentePerfilController::class, 'update']);
        Route::post('perfil/clave', [AgentePerfilController::class, 'cambiarClave']);
        Route::get('cuenta/respaldo', [CorreoRespaldoController::class, 'ver']);
        Route::post('cuenta/respaldo', [CorreoRespaldoController::class, 'guardar'])->middleware('throttle:6,1');
    });
});

// Asistente virtual del perfil de invitado (DeepSeek)
Route::post('v1/public/chatbot', [\App\Http\Controllers\Api\V1\ChatbotController::class, 'mensaje'])->middleware('throttle:20,1');
// El visitante pide ver un inmueble: llega al vendedor / inmobiliaria / agente como contacto + visita pendiente
Route::post('v1/public/visitas', [\App\Http\Controllers\Api\V1\VisitaPublicaController::class, 'store'])->middleware('throttle:6,1');
