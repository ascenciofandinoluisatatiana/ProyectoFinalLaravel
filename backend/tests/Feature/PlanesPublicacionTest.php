<?php

namespace Tests\Feature;

use App\Models\Membresia;
use App\Models\Pago;
use App\Models\PlanPublicacion;
use App\Models\Propiedad;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Planes nuevos de publicación (B1 a B5b): comprar, vencer, ordenar en el portal y filtrar. */
class PlanesPublicacionTest extends TestCase
{
    use RefreshDatabase;

    private User $vendedor;

    private User $otro;

    protected function setUp(): void
    {
        parent::setUp();

        // Sin captcha y sin llaves de Wompi: el pago queda en modo simulado (se aprueba de una vez)
        config([
            'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null,
            'services.wompi.public_key' => null, 'services.wompi.integrity_secret' => null, 'services.wompi.events_secret' => null,
        ]);

        $dep = DB::table('departamentos')->insertGetId(['codigo_dane' => '73', 'nombre' => 'Tolima', 'activo' => true]);
        DB::table('municipios')->insert(['departamento_id' => $dep, 'codigo_dane' => '73001', 'nombre' => 'Ibagué', 'activo' => true]);

        $this->vendedor = $this->usuario('vendedor', ['publicaciones_gratis' => 5]);
        $this->otro = $this->usuario('vendedor');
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

    /** Crea un inmueble del vendedor por la API. */
    private function crear(array $extra = []): int
    {
        return (int) $this->actingAs($this->vendedor)->postJson('/api/v1/vendedor/propiedades', $this->datos($extra))
            ->assertCreated()->json('data.id');
    }

    private function plan(string $tipo, int $dias): PlanPublicacion
    {
        return PlanPublicacion::where('tipo', $tipo)->where('dias', $dias)->firstOrFail();
    }

    private function idsPublicos(array $query = []): array
    {
        return collect($this->getJson('/api/v1/public/propiedades?' . http_build_query($query))->assertOk()->json('data'))
            ->pluck('id')->all();
    }

    private function medalla(int $propiedadId): void
    {
        Membresia::create([
            'user_id' => $this->vendedor->id, 'propiedad_id' => $propiedadId, 'plan' => 'mensual', 'precio' => 59900,
            'estado' => 'activa', 'fecha_inicio' => now('America/Bogota')->toDateString(), 'fecha_fin' => now('America/Bogota')->addMonth()->toDateString(),
        ]);
    }

    /* ---------------- B1 / B3: planes y compra ---------------- */

    public function test_nadie_compra_planes_para_la_propiedad_de_otro(): void
    {
        $id = $this->crear(['estado' => 'borrador']);

        $this->actingAs($this->otro)
            ->postJson("/api/v1/vendedor/propiedades/{$id}/publicar-normal", ['plan_id' => $this->plan('normal', 7)->id])
            ->assertNotFound();
        $this->postJson("/api/v1/vendedor/propiedades/{$id}/posicionar", ['plan_id' => $this->plan('posicionamiento', 7)->id])
            ->assertNotFound();
    }

    /* ---------------- B5b: fechas en los listados de los paneles ---------------- */

    /* ---------------- B4: vencimiento automático ---------------- */

    public function test_al_vencer_la_publicacion_normal_se_elimina_del_portal(): void
    {
        $id = $this->crear();
        DB::table('propiedades')->where('id', $id)->update(['publicada_hasta' => now()->subHour(), 'posicionada_hasta' => now()->addDays(2)]);

        $this->artisan('propiedades:vencer-planes')->assertSuccessful();

        $this->assertNull(Propiedad::find($id));                       // eliminada (borrado suave)
        $this->assertNotNull(Propiedad::withTrashed()->find($id));     // pero queda guardada
        $this->assertNotContains($id, $this->idsPublicos());
    }

    public function test_al_vencer_el_posicionamiento_la_propiedad_sigue_publicada(): void
    {
        $id = $this->crear();
        DB::table('propiedades')->where('id', $id)->update(['posicionada_hasta' => now()->subMinute()]);

        $this->artisan('propiedades:vencer-planes')->assertSuccessful();

        $p = Propiedad::findOrFail($id);
        $this->assertSame('publicada', $p->estado);
        $this->assertNull($p->posicionada_hasta);
        $this->assertContains($id, $this->idsPublicos());
    }

    public function test_con_oro_plata_o_bronce_vigente_no_se_elimina(): void
    {
        $id = $this->crear();
        $this->medalla($id);
        DB::table('propiedades')->where('id', $id)->update(['publicada_hasta' => now()->subHour()]);

        $this->artisan('propiedades:vencer-planes')->assertSuccessful();

        $p = Propiedad::findOrFail($id);
        $this->assertSame('publicada', $p->estado);
        $this->assertNotNull($p->publicada_hasta);                    // vive hasta que termine la membresía vieja
        $this->assertTrue(\Illuminate\Support\Carbon::parse($p->publicada_hasta)->isFuture());
    }

    public function test_solo_ver_no_cambia_nada(): void
    {
        $id = $this->crear();
        DB::table('propiedades')->where('id', $id)->update(['publicada_hasta' => now()->subHour()]);

        $this->artisan('propiedades:vencer-planes', ['--solo-ver' => true])->assertSuccessful();

        $this->assertSame('publicada', Propiedad::findOrFail($id)->estado);
    }

    /* ---------------- B5: orden y filtros en la API pública ---------------- */

    public function test_una_posicionada_vencida_vuelve_a_su_lugar_por_fecha(): void
    {
        $vieja = $this->crear(['direccion' => 'Cl 5 # 5-5']);
        $nueva = $this->crear(['direccion' => 'Cl 6 # 6-6']);
        DB::table('propiedades')->where('id', $vieja)->update(['posicionada_hasta' => now()->subDay()]);

        $orden = array_values(array_intersect($this->idsPublicos(), [$vieja, $nueva]));

        $this->assertSame([$nueva, $vieja], $orden);
    }

    public function test_filtros_de_metros_cuadrados_banos_y_estrato(): void
    {
        $grande = $this->crear(['direccion' => 'Cl 7 # 7-7', 'area' => 120, 'banos' => 3, 'estrato' => 5]);
        $chica = $this->crear(['direccion' => 'Cl 8 # 8-8', 'area' => 55, 'banos' => 1, 'estrato' => 2]);

        $this->assertContains($grande, $this->idsPublicos(['area_min' => 100]));
        $this->assertNotContains($chica, $this->idsPublicos(['area_min' => 100]));

        $this->assertContains($grande, $this->idsPublicos(['banos_min' => 2]));
        $this->assertNotContains($chica, $this->idsPublicos(['banos_min' => 2]));

        $this->assertContains($chica, $this->idsPublicos(['estrato' => 2]));
        $this->assertNotContains($grande, $this->idsPublicos(['estrato' => 2]));

        // Combinados
        $this->assertSame([$grande], array_values(array_intersect($this->idsPublicos(['area_min' => 100, 'banos_min' => 3, 'estrato' => 5]), [$grande, $chica])));
    }
}