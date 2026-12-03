<?php

namespace Tests\Feature;

use App\Models\CompraPaquete;
use App\Models\Lead;
use App\Models\Pago;
use App\Models\PaquetePublicacion;
use App\Models\Propiedad;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pagos con Wompi: paquetes de publicación, resultado y webhook. */
class PagosWompiTest extends TestCase
{
    use RefreshDatabase;

    private User $inmo;

    protected function setUp(): void
    {
        parent::setUp();
        $rol = Role::firstOrCreate(['nombre' => 'inmobiliaria'], ['descripcion' => 'inmobiliaria']);
        $this->inmo = User::forceCreate([
            'name' => 'Inmo Pagos', 'email' => 'pagos' . uniqid() . '@umbral.test', 'password' => 'Umbral2026*',
            'role_id' => $rol->id, 'estado' => 'activo', 'telefono' => '3000000000',
        ]);
    }

    private function conWompi(): void
    {
        config([
            'services.wompi.public_key' => 'pub_test_abc',
            'services.wompi.integrity_secret' => 'test_integrity_123',
            'services.wompi.events_secret' => 'test_events_456',
            'services.wompi.api_url' => 'https://sandbox.wompi.co/v1',
            'services.wompi.checkout_url' => 'https://checkout.wompi.co/p/',
        ]);
    }

    /** Wompi responde la transacción $id con este estado y valor. */
    private array $respuestaWompi = [];

    private function wompiResponde(string $id, string $referencia, string $estado, int $centavos): void
    {
        $this->respuestaWompi = [
            'id' => $id, 'reference' => $referencia, 'status' => $estado,
            'amount_in_cents' => $centavos, 'currency' => 'COP', 'payment_method_type' => 'PSE',
        ];
        // Se registra una sola vez y responde lo último que se configuró
        Http::fake(fn () => Http::response(['data' => $this->respuestaWompi]));
    }

    /** Compra el paquete de $cantidad propiedades (10 = $49.900, 20 = $89.900). */
    private function comprar(int $cantidad)
    {
        $paquete = PaquetePublicacion::where('cantidad', $cantidad)->firstOrFail();

        return $this->actingAs($this->inmo)->postJson('/api/v1/inmobiliaria/paquetes-publicacion/comprar', ['paquete_id' => $paquete->id]);
    }

    private function propiedad(array $extra = []): Propiedad
    {
        return Propiedad::create(array_merge([
            'user_id' => $this->inmo->id, 'tipo' => 'casa', 'operacion' => 'venta', 'precio' => 350000000,
            'departamento' => 'Tolima', 'ciudad' => 'Ibagué', 'barrio' => 'Belén', 'direccion' => 'Cra 1 # ' . uniqid(),
            'lat' => 4.43, 'lng' => -75.2, 'habitaciones' => 3, 'banos' => 2, 'parqueaderos' => 1, 'area' => 120,
            'estado' => 'publicada',
        ], $extra));
    }

    public function test_sin_llaves_el_paquete_se_simula_y_queda_registrado(): void
    {
        $this->comprar(20)->assertCreated()->assertJsonPath('checkout_url', null)->assertJsonPath('cupos_disponibles', 20);

        $pago = Pago::sole();
        $this->assertSame(['aprobado', 'simulado'], [$pago->estado, $pago->proveedor]);
        $this->assertSame(8990000, $pago->monto_centavos);
        $this->assertSame($pago->referencia, CompraPaquete::sole()->pago_referencia);
        $this->getJson('/api/v1/inmobiliaria/paquetes-publicacion')->assertJsonPath('simulado', true)->assertJsonCount(1, 'compras');
        $this->getJson('/api/v1/inmobiliaria/membresia/pagos?propiedad_id=paquetes')->assertOk()->assertJsonPath('total_aprobado', 89900);
    }

    public function test_paquete_con_wompi_se_entrega_solo_cuando_wompi_aprueba(): void
    {
        $this->conWompi();

        $r = $this->comprar(10)->assertOk();
        $pago = Pago::sole();

        // La URL lleva la firma de integridad correcta: SHA256(referencia + centavos + moneda + secreto)
        parse_str(parse_url($r->json('checkout_url'), PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://checkout.wompi.co/p/?', $r->json('checkout_url'));
        $this->assertSame('4990000', $q['amount-in-cents']);
        $this->assertSame(hash('sha256', $pago->referencia . '4990000COPtest_integrity_123'), $q['signature:integrity']);
        $this->assertStringEndsWith('/pago/resultado.html', $q['redirect-url']);
        $this->assertSame(0, CompraPaquete::count());

        // Vuelve de Wompi con ?id= y el pago fue aprobado
        $this->wompiResponde('tx-1', $pago->referencia, 'APPROVED', 4990000);
        $this->getJson('/api/v1/public/pagos/estado?id=tx-1')->assertOk()
            ->assertJsonPath('data.estado', 'aprobado')
            ->assertJsonPath('data.volver', '/inmobiliaria/membresia.html');

        // Consultar otra vez no entrega un segundo paquete
        $this->getJson('/api/v1/public/pagos/estado?id=tx-1')->assertOk();
        $this->assertSame(1, CompraPaquete::count());
        $this->assertSame($pago->referencia, CompraPaquete::sole()->pago_referencia);
    }

    public function test_pago_rechazado_o_con_valor_alterado_no_activa_nada(): void
    {
        $this->conWompi();
        $this->comprar(20)->assertOk();
        $pago = Pago::sole();

        $this->wompiResponde('tx-2', $pago->referencia, 'DECLINED', 8990000);
        $this->getJson('/api/v1/public/pagos/estado?id=tx-2')->assertJsonPath('data.estado', 'rechazado');

        $this->wompiResponde('tx-3', $pago->referencia, 'APPROVED', 100);   // alguien cambió el valor
        $this->getJson('/api/v1/public/pagos/estado?id=tx-3')->assertJsonPath('data.estado', 'error');
        $this->assertSame(0, CompraPaquete::count());
    }

    public function test_webhook_valida_la_firma_de_wompi(): void
    {
        $this->conWompi();
        $this->comprar(20)->assertOk();
        $pago = Pago::sole();

        $evento = [
            'event' => 'transaction.updated',
            'data' => ['transaction' => [
                'id' => 'tx-5', 'reference' => $pago->referencia, 'status' => 'APPROVED',
                'amount_in_cents' => 8990000, 'payment_method_type' => 'NEQUI',
            ]],
            'signature' => ['properties' => ['transaction.id', 'transaction.status', 'transaction.amount_in_cents']],
            'timestamp' => 1761000000,
        ];

        // Firma falsa → se ignora
        $this->postJson('/api/v1/pagos/wompi/eventos', $evento, ['X-Event-Checksum' => 'falsa'])->assertStatus(400);
        $this->assertSame('pendiente', $pago->fresh()->estado);

        $checksum = hash('sha256', 'tx-5APPROVED8990000' . '1761000000' . 'test_events_456');
        $this->postJson('/api/v1/pagos/wompi/eventos', $evento, ['X-Event-Checksum' => $checksum])->assertOk();

        $this->assertSame(['aprobado', 'NEQUI'], [$pago->fresh()->estado, $pago->fresh()->metodo]);
        $this->assertSame(1, CompraPaquete::count());
    }
}
