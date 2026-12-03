<?php

namespace Tests\Feature;

use App\Models\CompraPaquete;
use App\Models\PaquetePublicacion;
use App\Models\Propiedad;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Paquetes de publicación: 1 gratis de 30 días, paquetes de 1, 10, 20 y 100 de 60 días, y el vencimiento. */
class PaquetesPublicacionTest extends TestCase
{
    use RefreshDatabase;

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();

        // Sin captcha y sin llaves de pasarela: el pago queda en modo simulado (se aprueba de una vez)
        config([
            'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'services.wompi.public_key' => null, 'services.wompi.integrity_secret' => null, 'services.wompi.events_secret' => null,
        ]);

        $dep = DB::table('departamentos')->insertGetId(['codigo_dane' => '73', 'nombre' => 'Tolima', 'activo' => true]);
        DB::table('municipios')->insert(['departamento_id' => $dep, 'codigo_dane' => '73001', 'nombre' => 'Ibagué', 'activo' => true]);

        $this->vendedor = $this->usuario('vendedor', ['publicaciones_gratis' => 1]);
    }

    private function usuario(string $rol, array $extra = []): User
    {
        $role = Role::firstOrCreate(['nombre' => $rol], ['descripcion' => $rol]);

        return User::forceCreate(array_merge([
            'name' => ucfirst($rol) . ' prueba',
            'email' => $rol . uniqid() . '@umbral.test',
            'password' => 'Umbral2026*',
            'role_id' => $role->id,
            'estado' => 'activo',
        ], $extra));
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'tipo' => 'apartamento', 'operacion' => 'venta', 'precio' => 350000000,
            'departamento' => 'Tolima', 'ciudad' => 'Ibagué', 'barrio' => 'Belén',
            'direccion' => 'Cra 4 # 12-30', 'lat' => 4.438, 'lng' => -75.205,
            'habitaciones' => 3, 'banos' => 2, 'parqueaderos' => 1, 'area' => 90, 'estrato' => 4,
        ], $extra);
    }

    /** Crea un inmueble publicado del vendedor por la API. */
    private function crear(array $extra = []): array
    {
        return $this->actingAs($this->vendedor)
            ->postJson('/api/v1/vendedor/propiedades', $this->datos(['estado' => 'publicada'] + $extra))
            ->assertCreated()->json();
    }

    public function test_el_catalogo_arranca_con_1_10_20_y_100_propiedades_de_60_dias(): void
    {
        $this->assertSame([1, 10, 20, 100], PaquetePublicacion::orderBy('cantidad')->pluck('cantidad')->all());
        $this->assertSame([60], PaquetePublicacion::pluck('dias')->unique()->values()->all());
    }

    public function test_la_primera_publicacion_es_gratis_y_dura_30_dias(): void
    {
        $r = $this->crear();
        $this->assertFalse($r['en_espera_pago']);

        $p = Propiedad::findOrFail($r['data']['id']);
        $this->assertSame('publicada', $p->estado);
        $this->assertTrue((bool) $p->es_gratis);
        $this->assertEqualsWithDelta(30, now()->diffInDays($p->publicada_hasta, false), 1);
    }

    public function test_la_segunda_queda_en_espera_de_pago_hasta_comprar_un_paquete(): void
    {
        $this->crear();
        $r = $this->crear();

        $this->assertTrue($r['en_espera_pago']);
        $p = Propiedad::findOrFail($r['data']['id']);
        $this->assertSame('borrador', $p->estado);
        $this->assertTrue((bool) $p->en_espera_pago);
    }

    public function test_al_comprar_un_paquete_se_publica_la_que_estaba_en_espera_por_60_dias(): void
    {
        $this->crear();
        $enEspera = Propiedad::findOrFail($this->crear()['data']['id']);

        $paquete = PaquetePublicacion::where('cantidad', 10)->firstOrFail();
        $this->actingAs($this->vendedor)->postJson('/api/v1/vendedor/paquetes-publicacion/comprar', ['paquete_id' => $paquete->id])
            ->assertCreated()->assertJsonPath('cupos_disponibles', 9);

        $enEspera->refresh();
        $this->assertSame('publicada', $enEspera->estado);
        $this->assertFalse((bool) $enEspera->es_gratis);
        $this->assertEqualsWithDelta(60, now()->diffInDays($enEspera->publicada_hasta, false), 1);
        $this->assertSame(1, CompraPaquete::where('user_id', $this->vendedor->id)->firstOrFail()->usadas);
    }

    public function test_un_paquete_de_1_publica_una_sola_propiedad_mas(): void
    {
        $this->crear();
        $paquete = PaquetePublicacion::where('cantidad', 1)->firstOrFail();
        $this->actingAs($this->vendedor)->postJson('/api/v1/vendedor/paquetes-publicacion/comprar', ['paquete_id' => $paquete->id])->assertCreated();

        $this->assertFalse($this->crear()['en_espera_pago']);
        $this->assertTrue($this->crear()['en_espera_pago']);
    }

    public function test_el_listado_muestra_lo_disponible_y_las_compras(): void
    {
        $this->actingAs($this->vendedor)->getJson('/api/v1/vendedor/paquetes-publicacion')
            ->assertOk()
            ->assertJsonPath('gratis_disponibles', 1)
            ->assertJsonPath('dias_gratis', 30)
            ->assertJsonPath('cupos_disponibles', 0)
            ->assertJsonCount(4, 'paquetes')
            ->assertJsonPath('simulado', true)
            ->assertJsonCount(0, 'publicaciones');
    }

    public function test_el_listado_muestra_cada_publicacion_con_su_vencimiento(): void
    {
        $id = $this->crear()['data']['id'];

        $r = $this->actingAs($this->vendedor)->getJson('/api/v1/vendedor/paquetes-publicacion')->assertOk();
        $r->assertJsonCount(1, 'publicaciones')
            ->assertJsonPath('publicaciones.0.id', $id)
            ->assertJsonPath('publicaciones.0.es_gratis', true)
            ->assertJsonPath('publicaciones.0.dias_restantes', 30)
            ->assertJsonPath('gratis_disponibles', 0);
        $this->assertNotNull($r->json('publicaciones.0.publicada_hasta'));
    }

    public function test_un_paquete_desactivado_no_se_puede_comprar(): void
    {
        $paquete = PaquetePublicacion::where('cantidad', 20)->firstOrFail();
        $paquete->update(['activo' => false]);

        $this->actingAs($this->vendedor)->postJson('/api/v1/vendedor/paquetes-publicacion/comprar', ['paquete_id' => $paquete->id])
            ->assertStatus(422);
    }

    public function test_al_vencer_la_propiedad_se_elimina_pero_queda_guardada(): void
    {
        $id = $this->crear()['data']['id'];
        Propiedad::whereKey($id)->update(['publicada_hasta' => now()->subMinute()]);

        $this->artisan('propiedades:vencer-planes')->assertSuccessful();

        $this->assertNull(Propiedad::find($id));
        $this->assertNotNull(Propiedad::withTrashed()->find($id)?->deleted_at);
    }

    public function test_la_publicacion_gratis_usada_no_se_recupera_al_vencer(): void
    {
        $id = $this->crear()['data']['id'];
        Propiedad::whereKey($id)->update(['publicada_hasta' => now()->subMinute()]);
        $this->artisan('propiedades:vencer-planes')->assertSuccessful();

        $this->assertTrue($this->crear()['en_espera_pago']);
    }

    public function test_el_administrador_crea_edita_y_borra_paquetes(): void
    {
        $admin = $this->usuario('administrador');

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/membresias/paquetes-publicacion', [
            'nombre' => 'Paquete 50', 'cantidad' => 50, 'dias' => 60, 'precio' => 180000,
        ])->assertCreated()->json('paquetes.4.id');
        $this->assertDatabaseHas('paquetes_publicacion', ['cantidad' => 50, 'precio' => 180000]);

        $this->putJson('/api/v1/admin/membresias/paquetes-publicacion/' . $id, [
            'nombre' => 'Paquete 50', 'cantidad' => 50, 'dias' => 90, 'precio' => 150000, 'activo' => false,
        ])->assertOk();
        $this->assertDatabaseHas('paquetes_publicacion', ['id' => $id, 'dias' => 90, 'precio' => 150000, 'activo' => false]);

        $this->postJson('/api/v1/admin/membresias/paquetes-publicacion', [
            'nombre' => 'Repetido', 'cantidad' => 10, 'dias' => 60, 'precio' => 1000,
        ])->assertStatus(422)->assertJsonValidationErrors('cantidad');

        $this->deleteJson('/api/v1/admin/membresias/paquetes-publicacion/' . $id)->assertOk();
        $this->assertDatabaseMissing('paquetes_publicacion', ['id' => $id]);
    }

    public function test_el_portal_muestra_primero_las_pagadas_y_al_final_las_gratis(): void
    {
        $gratis = $this->crear(['barrio' => 'Gratis'])['data']['id'];
        $paquete = PaquetePublicacion::where('cantidad', 10)->firstOrFail();
        $this->actingAs($this->vendedor)->postJson('/api/v1/vendedor/paquetes-publicacion/comprar', ['paquete_id' => $paquete->id])->assertCreated();
        $pagada = $this->crear(['barrio' => 'Pagada'])['data']['id'];

        // La gratis es la más nueva y aun así va después de la pagada
        Propiedad::whereKey($gratis)->update(['created_at' => now()->addHour()]);
        auth()->logout();

        $lista = collect($this->getJson('/api/v1/public/propiedades')->assertOk()->json('data'));
        $this->assertSame([$pagada, $gratis], $lista->pluck('id')->all());
        $this->assertSame([true, false], $lista->pluck('paga')->all());

        // También al filtrar
        $this->assertSame([$pagada, $gratis], collect($this->getJson('/api/v1/public/propiedades?operacion=venta&tipo=apartamento')->json('data'))->pluck('id')->all());
    }

    public function test_el_administrador_ve_las_compras_con_lo_que_le_queda_a_cada_cuenta(): void
    {
        $this->crear();   // gasta la gratis
        $paquete = PaquetePublicacion::where('cantidad', 10)->firstOrFail();
        $this->actingAs($this->vendedor)->postJson('/api/v1/vendedor/paquetes-publicacion/comprar', ['paquete_id' => $paquete->id])->assertCreated();
        $this->crear();   // gasta 1 del paquete

        $this->actingAs($this->usuario('administrador'))
            ->getJson('/api/v1/admin/membresias/paquetes-publicacion/compras?rol=vendedor')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('datos.0.paquete', 'Paquete 10')
            ->assertJsonPath('datos.0.rol', 'vendedor')
            ->assertJsonPath('datos.0.usadas', 1)
            ->assertJsonPath('datos.0.restantes', 9);

        $this->getJson('/api/v1/admin/membresias/paquetes-publicacion/compras?rol=inmobiliaria')
            ->assertOk()->assertJsonPath('total', 0);
    }

    public function test_un_vendedor_no_puede_editar_paquetes(): void
    {
        $this->actingAs($this->vendedor)->getJson('/api/v1/admin/membresias/paquetes-publicacion')->assertStatus(403);
    }
}
