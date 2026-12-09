<?php

namespace Tests\Feature;

use App\Models\Aroma;
use App\Models\Branch;
use App\Models\PaymentMethod;
use App\Models\PointPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\AromaSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\PerfumeCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PointTerminalTest extends TestCase
{
    use RefreshDatabase;

    private const TERMINAL = 'NEWLAND_N950__N950NCB801293324';

    private Branch $matriz;

    private User $vendedor;

    private Product $carlos;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.mercadopago_point.access_token' => 'APP_USR-test',
            'services.mercadopago_point.webhook_secret' => 'secreto',
        ]);

        $this->seed([RolesAndPermissionsSeeder::class, PaymentMethodSeeder::class, PerfumeCatalogSeeder::class, AromaSeeder::class]);

        $this->matriz = Branch::where('slug', 'matriz')->first();
        $this->matriz->update(['mp_terminal_id' => self::TERMINAL, 'mp_terminal_enabled' => true]);

        $this->vendedor = User::factory()->create(['username' => 'v'.uniqid(), 'branch_id' => $this->matriz->id, 'is_active' => true]);
        $this->vendedor->assignRole('vendedor');

        $this->carlos = Product::where('name', 'CARLOS 70ML')->first();
        $this->carlos->update(['price' => 350]);

        $super = User::factory()->create(['username' => 's'.uniqid(), 'is_active' => true]);
        $super->assignRole('SuperAdmin');
        $this->actingAs($super)->post('/admin/inventory/entry', [
            'branch_id' => $this->matriz->id, 'type' => 'entrada',
            'items' => [['product_id' => $this->carlos->id, 'quantity' => 10]],
        ]);
    }

    private function order(string $status, string $amount = '700.00'): array
    {
        return [
            'id' => 'ORD01TEST',
            'type' => 'point',
            'status' => $status,
            'status_detail' => $status,
            'transactions' => ['payments' => [[
                'id' => 'PAY01TEST', 'amount' => $amount, 'status' => $status, 'status_detail' => $status,
                'payment_method' => ['id' => 'visa', 'type' => 'credit_card'],
            ]]],
        ];
    }

    private function sell(array $payment)
    {
        return $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => 2]],
            'payments' => [$payment],
        ]);
    }

    public function test_cobro_en_terminal_y_venta_con_pago_aprobado(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response($this->order('created'), 201),
            'api.mercadopago.com/v1/orders/ORD01TEST' => Http::response($this->order('processed')),
        ]);

        $charge = $this->actingAs($this->vendedor)->postJson('/admin/pos/terminal/charge', ['amount' => 700])
            ->assertOk()
            ->assertJson(['status' => 'created', 'final' => false]);

        Http::assertSent(fn ($r) => $r->url() === 'https://api.mercadopago.com/v1/orders'
            && $r['type'] === 'point'
            && $r['config']['point']['terminal_id'] === self::TERMINAL
            && $r['transactions']['payments'][0]['amount'] === '700.00'
            && $r->hasHeader('X-Idempotency-Key'));

        $id = $charge->json('id');

        // Aún no aprobado: la venta no se puede registrar con ese cobro
        $this->sell(['payment_method_id' => PaymentMethod::where('code', 'card')->value('id'), 'amount' => 700, 'point_payment_id' => $id])
            ->assertSessionHasErrors('sale');

        // El POS consulta el estado (respaldo si el webhook no llega)
        $this->travel(5)->seconds();
        $this->actingAs($this->vendedor)->getJson("/admin/pos/terminal/{$id}")->assertJson(['status' => 'processed', 'approved' => true]);

        $this->sell(['payment_method_id' => PaymentMethod::where('code', 'card')->value('id'), 'amount' => 700, 'point_payment_id' => $id])
            ->assertSessionHasNoErrors();

        $sale = Sale::first();
        $this->assertSame($sale->id, PointPayment::find($id)->sale_id);
        $this->assertSame('Mercado Pago PAY01TEST', $sale->payments()->first()->reference);

        // El mismo cobro no sirve para otra venta
        $this->sell(['payment_method_id' => PaymentMethod::where('code', 'card')->value('id'), 'amount' => 700, 'point_payment_id' => $id])
            ->assertSessionHasErrors('sale');
    }

    public function test_webhook_valida_firma_y_actualiza_estado(): void
    {
        $payment = PointPayment::create([
            'branch_id' => $this->matriz->id, 'user_id' => $this->vendedor->id, 'terminal_id' => self::TERMINAL,
            'external_reference' => 'pos-1-test', 'order_id' => 'ORD01TEST', 'amount' => 700, 'status' => 'at_terminal',
        ]);

        $body = ['type' => 'order', 'action' => 'order.processed', 'data' => $this->order('processed')];

        // Firma falsa: se rechaza
        $this->postJson('/mercadopago/point/webhook?data.id=ORD01TEST&type=order', $body, ['x-signature' => 'ts=1,v1=abc', 'x-request-id' => 'r1'])
            ->assertStatus(401);
        $this->assertSame('at_terminal', $payment->fresh()->status);

        $ts = '1765300000';
        $v1 = hash_hmac('sha256', "id:ord01test;request-id:r1;ts:{$ts};", 'secreto');

        $this->postJson('/mercadopago/point/webhook?data.id=ORD01TEST&type=order', $body, ['x-signature' => "ts={$ts},v1={$v1}", 'x-request-id' => 'r1'])
            ->assertOk();

        $payment->refresh();
        $this->assertSame('processed', $payment->status);
        $this->assertSame('PAY01TEST', $payment->payment_id);
        $this->assertNotNull($payment->paid_at);
    }

    public function test_terminal_desactivada_no_cobra_y_cancelar_cobro(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response($this->order('created'), 201),
            'api.mercadopago.com/v1/orders/ORD01TEST/cancel' => Http::response($this->order('canceled')),
        ]);

        $id = $this->actingAs($this->vendedor)->postJson('/admin/pos/terminal/charge', ['amount' => 700])->json('id');

        $this->actingAs($this->vendedor)->postJson("/admin/pos/terminal/{$id}/cancel")
            ->assertOk()->assertJson(['status' => 'canceled', 'final' => true]);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/cancel') && $r->hasHeader('x-allow-cancelable-status', 'at_terminal'));

        $this->matriz->update(['mp_terminal_enabled' => false]);
        $this->actingAs($this->vendedor)->postJson('/admin/pos/terminal/charge', ['amount' => 700])->assertStatus(422);
    }

    public function test_pantalla_de_configuracion_solo_para_administracion(): void
    {
        $this->actingAs($this->vendedor)->get('/admin/terminal')->assertForbidden();

        $super = User::factory()->create(['username' => 'x'.uniqid(), 'is_active' => true]);
        $super->assignRole('SuperAdmin');
        $this->actingAs($super)->get('/admin/terminal')->assertOk();
    }
}
