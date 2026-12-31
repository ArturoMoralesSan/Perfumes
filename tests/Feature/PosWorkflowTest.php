<?php

namespace Tests\Feature;

use App\Models\Aroma;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CashClosing;
use App\Models\FragranceBottle;
use App\Models\InventoryMovement;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\StockTransfer;
use App\Models\User;
use App\View\Composers\MenuComposer;
use Database\Seeders\AromaSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\PerfumeCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PosWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $matriz;

    private Branch $centro;

    private User $super;

    private User $vendedor;

    private User $vendedorCentro;

    private Product $carlos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, PaymentMethodSeeder::class, PerfumeCatalogSeeder::class, AromaSeeder::class]);

        $this->matriz = Branch::where('slug', 'matriz')->first();
        $this->centro = Branch::create([
            'name' => 'Centro', 'slug' => 'centro', 'code' => 'CEN',
            'street' => 'X', 'exterior_number' => '1', 'neighborhood' => 'Centro',
            'postal_code' => '34000', 'city' => 'Durango', 'state' => 'Durango',
        ]);

        $this->super = $this->user('SuperAdmin', null);
        $this->vendedor = $this->user('vendedor', $this->matriz->id);
        $this->vendedorCentro = $this->user('vendedor', $this->centro->id);

        $this->carlos = Product::where('name', 'C. 70ML')->first();
        $this->carlos->update(['price' => 350, 'fragrance_grams' => 20]);

        // Sin stock de fragancia no se puede vender nada que lleve fragancia.
        foreach ([$this->matriz, $this->centro] as $branch) {
            foreach (['M1092', 'F1283'] as $code) {
                FragranceBottle::create(['branch_id' => $branch->id, 'aroma_id' => Aroma::where('code', $code)->value('id'), 'location' => 'nuevos', 'grams' => 1000]);
            }
        }
    }

    private function user(string $role, ?int $branchId): User
    {
        $user = User::factory()->create(['username' => 'u'.uniqid(), 'branch_id' => $branchId, 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function method(string $code): int
    {
        return PaymentMethod::where('code', $code)->value('id');
    }

    private function stock(Branch $branch, Product $product): int
    {
        return (int) BranchStock::where('branch_id', $branch->id)->where('product_id', $product->id)->value('stock');
    }

    private function entry(Branch $branch, int $qty): void
    {
        $this->actingAs($this->super)->post('/admin/inventory/entry', [
            'branch_id' => $branch->id,
            'type' => 'entrada',
            'items' => [['product_id' => $this->carlos->id, 'quantity' => $qty]],
        ])->assertRedirect();
    }

    private function sell(User $seller, int $qty, array $payments, ?float $cashReceived = null)
    {
        return $this->actingAs($seller)->post('/admin/pos', [
            'items' => [['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => $qty]],
            'payments' => $payments,
            'cash_received' => $cashReceived,
        ]);
    }

    public function test_venta_completa_descuenta_stock_y_registra_vendedor(): void
    {
        $this->entry($this->matriz, 10);
        $this->assertSame(10, $this->stock($this->matriz, $this->carlos));

        $this->sell($this->vendedor, 2, [
            ['payment_method_id' => $this->method('cash'), 'amount' => 400],
            ['payment_method_id' => $this->method('card'), 'amount' => 300, 'reference' => 'AUT123456'],
        ], 500)->assertRedirect()->assertSessionHasNoErrors();

        $sale = Sale::first();
        $this->assertSame('MTZ-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT), $sale->folio);
        $this->assertSame($this->vendedor->id, $sale->seller_id);
        $this->assertSame($this->matriz->id, $sale->branch_id);
        $this->assertEquals(700, $sale->total);
        $this->assertEquals(100, $sale->change_given);
        $this->assertSame(8, $this->stock($this->matriz, $this->carlos));
        $this->assertSame(2, InventoryMovement::count()); // entrada + venta
    }

    public function test_venta_combinando_las_tres_formas_de_pago(): void
    {
        $this->entry($this->matriz, 5);

        $this->sell($this->vendedor, 3, [
            ['payment_method_id' => $this->method('cash'), 'amount' => 300],
            ['payment_method_id' => $this->method('card'), 'amount' => 500, 'reference' => 'AUT123456'],
            ['payment_method_id' => $this->method('transfer'), 'amount' => 250],
        ], 500)->assertRedirect()->assertSessionHasNoErrors();

        $sale = Sale::with('payments')->first();
        $this->assertEquals(1050, $sale->total);
        $this->assertCount(3, $sale->payments);
        $this->assertEquals(200, $sale->change_given);
    }

    public function test_tarjeta_requiere_referencia_del_voucher(): void
    {
        $this->entry($this->matriz, 5);

        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('card'), 'amount' => 350]])
            ->assertSessionHasErrors();
        $this->assertSame(0, Sale::count());

        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('card'), 'amount' => 350, 'reference' => ' 004512 ']])
            ->assertSessionHasNoErrors();
        $this->assertSame('004512', Sale::first()->payments()->first()->reference);
    }

    public function test_no_se_repite_la_misma_forma_de_pago(): void
    {
        $this->entry($this->matriz, 5);

        $this->sell($this->vendedor, 1, [
            ['payment_method_id' => $this->method('cash'), 'amount' => 200],
            ['payment_method_id' => $this->method('cash'), 'amount' => 150],
        ], 350)->assertSessionHasErrors('payments.1.payment_method_id');

        $this->assertSame(0, Sale::count());
    }

    public function test_relleno_se_vende_sin_inventario(): void
    {
        $relleno = Product::where('name', 'RELLENO 60ML')->first();
        $relleno->update(['price' => 188, 'fragrance_grams' => 30]);
        $this->assertFalse($relleno->track_stock);

        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [['product_id' => $relleno->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => 3]],
            'payments' => [['payment_method_id' => $this->method('cash'), 'amount' => 564]],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(564, Sale::first()->total);
        $this->assertFalse(BranchStock::where('product_id', $relleno->id)->exists());
        $this->assertFalse(InventoryMovement::where('product_id', $relleno->id)->exists());
    }

    public function test_conteo_fisico_deja_la_existencia_contada(): void
    {
        $this->entry($this->matriz, 10);
        $stock = fn () => BranchStock::where('branch_id', $this->matriz->id)->where('product_id', $this->carlos->id)->value('stock');
        $count = fn (array $item) => $this->actingAs($this->super)->post('/admin/inventory/entry', [
            'branch_id' => $this->matriz->id, 'type' => 'ajuste', 'notes' => 'Conteo semanal',
            'items' => [['product_id' => $this->carlos->id, ...$item]],
        ]);

        $count(['count' => 7])->assertSessionHasNoErrors();
        $this->assertSame(7, $stock());
        $this->assertSame(-3, InventoryMovement::where('type', 'ajuste')->latest('id')->first()->quantity);

        // Sin conteo no se toca la existencia.
        $count([])->assertSessionHasErrors('items.0.count');
        $this->assertSame(7, $stock());
    }

    public function test_venta_con_aroma_y_gramos_extras(): void
    {
        $grams = Product::where('name', 'GRAMOS EXTRAS')->first();
        $grams->update(['price' => 10]);
        $eros = Aroma::where('code', 'M1092')->first();

        $this->entry($this->matriz, 5);

        // Los gramos no llevan inventario: no admiten entradas
        $this->actingAs($this->super)->post('/admin/inventory/entry', [
            'branch_id' => $this->matriz->id, 'type' => 'entrada',
            'items' => [['product_id' => $grams->id, 'quantity' => 500]],
        ])->assertSessionHasErrors('items.0.product_id');

        // Sin aroma no se puede vender un envase
        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [['product_id' => $this->carlos->id, 'quantity' => 1]],
            'payments' => [['payment_method_id' => $this->method('cash'), 'amount' => 350]],
        ])->assertSessionHasErrors('sale');

        // C. 70ML EROS + 5 GR EROS; y el mismo envase con otro aroma en otra línea
        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [
                ['product_id' => $this->carlos->id, 'aroma_id' => $eros->id, 'quantity' => 1],
                ['product_id' => $grams->id, 'aroma_id' => $eros->id, 'quantity' => 5],
                ['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'F1283')->value('id'), 'quantity' => 1],
            ],
            'payments' => [['payment_method_id' => $this->method('cash'), 'amount' => 750]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::with('items')->first();
        $this->assertEquals(750, $sale->total);

        // El campo "Rellenable" se puede cambiar desde la lista
        $this->actingAs($this->vendedor)->patch("/admin/products/{$this->carlos->id}/refillable", ['is_refillable' => false])->assertForbidden();
        $this->actingAs($this->super)->patch('/admin/products/'.Product::where('name', 'BALON 100ML')->value('id').'/refillable', ['is_refillable' => true])->assertRedirect();
        $this->assertTrue(Product::where('name', 'BALON 100ML')->first()->is_refillable);

        // Un producto cerrado (crema) se vende sin aroma aunque llegue uno
        $crema = Product::where('name', 'CREMA MANOS')->first();
        $crema->update(['price' => 120]);
        $this->actingAs($this->super)->post('/admin/inventory/entry', [
            'branch_id' => $this->matriz->id, 'type' => 'entrada',
            'items' => [['product_id' => $crema->id, 'quantity' => 2]],
        ]);
        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [['product_id' => $crema->id, 'aroma_id' => $eros->id, 'quantity' => 1]],
            'payments' => [['payment_method_id' => $this->method('card'), 'amount' => 120, 'reference' => 'AUT123456']],
        ])->assertSessionHasNoErrors();
        $this->assertNull(Sale::latest('id')->first()->items()->first()->aroma_id);
        $this->assertSame(2, $sale->items->where('aroma_id', $eros->id)->count());
        $this->assertSame(3, $this->stock($this->matriz, $this->carlos)); // entrada 5 − 2 vendidos
        $this->assertFalse(BranchStock::where('product_id', $grams->id)->exists()); // gramos: sin inventario
        $this->assertFalse(InventoryMovement::where('product_id', $grams->id)->exists());

        $this->actingAs($this->super)->get('/admin/dashboard')
            ->assertInertia(fn ($page) => $page->where('byAroma.0.code', 'M1092')->where('byAroma.0.grams', 5));
    }

    /** Línea de muestra gratis: producto sin precio que lleva 5 g de fragancia por pieza. */
    private function sampleLine(int $qty = 1, bool $gift = true): array
    {
        $muestra = Product::where('name', 'MUESTRA 25ML')->first();
        $muestra->update(['price' => 0, 'is_refillable' => true, 'fragrance_grams' => 5, 'track_stock' => false]);

        return ['product_id' => $muestra->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => $qty, 'is_gift' => $gift, 'gift_reason' => $gift ? 'Cliente nuevo' : null];
    }

    private function gramsOf(string $code): float
    {
        return (float) FragranceBottle::where('branch_id', $this->matriz->id)->where('aroma_id', Aroma::where('code', $code)->value('id'))->sum('grams');
    }

    public function test_vendedora_da_muestra_gratis_con_ticket_en_cero(): void
    {
        $this->actingAs($this->vendedor)->post('/admin/pos', ['items' => [$this->sampleLine(2)], 'payments' => []])
            ->assertRedirect()->assertSessionHasNoErrors();

        $sale = Sale::with('items', 'payments')->first();
        $this->assertEquals(0, $sale->total);
        $this->assertCount(0, $sale->payments);
        $this->assertTrue($sale->items[0]->is_gift);
        $this->assertSame('Cliente nuevo', $sale->items[0]->gift_reason);
        $this->assertEquals(990, $this->gramsOf('M1092'));

        $this->get("/admin/sales/{$sale->id}/ticket")->assertOk()->assertSee('OBSEQUIO')->assertSee('$0.00');
        $this->get("/admin/sales/{$sale->id}/pdf")->assertOk();
        $this->get("/admin/sales/{$sale->id}")->assertOk();

        // No cuenta como venta ni como piezas vendidas; se reporta aparte.
        $this->actingAs($this->super)->get('/admin/dashboard')->assertInertia(fn ($page) => $page
            ->where('totals.sales', 0)->where('totals.units', 0)->count('byProduct', 0)
            ->where('gifts.0.quantity', 2)->where('gifts.0.grams', 10));

        // Al cancelar regresan los gramos.
        $this->post("/admin/sales/{$sale->id}/cancellation", ['reason' => 'Error de captura'])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $this->gramsOf('M1092'));
    }

    public function test_obsequio_junto_con_venta_cobrada_y_cierre(): void
    {
        $this->entry($this->matriz, 5);
        $paid = ['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => 1];

        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [$paid, $this->sampleLine(), [...$paid, 'is_gift' => true]],
            'payments' => [['payment_method_id' => $this->method('cash'), 'amount' => 350]],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(350, Sale::first()->total);
        $this->assertSame(3, $this->stock($this->matriz, $this->carlos)); // el envase regalado también sale del inventario
        $this->assertEquals(955, $this->gramsOf('M1092'));

        $this->post('/admin/closings', ['date' => today()->toDateString(), 'opening_cash' => 0, 'cash_counted' => 350])->assertSessionHasNoErrors();
        $closing = CashClosing::first();
        $this->assertSame(1, (int) $closing->sales_count);
        $this->assertSame(1, (int) $closing->items_count);
        $this->get("/admin/closings/{$closing->id}")->assertInertia(fn ($page) => $page->count('gifts', 2)->count('products', 1));
        $this->get("/admin/closings/{$closing->id}/pdf")->assertOk();
        $this->actingAs($this->super)->get('/admin/reports/export')->assertOk();
    }

    public function test_obsequio_exige_permiso_y_lo_cobrado_exige_pago_y_precio(): void
    {
        $this->entry($this->matriz, 5);
        $paid = ['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => 1];

        $this->actingAs($this->vendedor)->post('/admin/pos', ['items' => [$paid], 'payments' => []])->assertSessionHasErrors('sale');
        $this->post('/admin/pos', ['items' => [$this->sampleLine(1, false)], 'payments' => []])->assertSessionHasErrors('sale');

        Role::findByName('vendedor')->revokePermissionTo('sales.gift');
        $this->actingAs($this->vendedor->fresh())->post('/admin/pos', ['items' => [$this->sampleLine()], 'payments' => []])->assertSessionHasErrors('sale');

        $this->assertSame(0, Sale::count());
    }

    public function test_no_vende_sin_existencia_ni_con_pagos_incompletos(): void
    {
        $this->entry($this->matriz, 1);

        $this->sell($this->vendedor, 2, [['payment_method_id' => $this->method('cash'), 'amount' => 700]])
            ->assertSessionHasErrors('sale');

        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('cash'), 'amount' => 100]])
            ->assertSessionHasErrors('sale');

        $this->assertSame(0, Sale::count());
        $this->assertSame(1, $this->stock($this->matriz, $this->carlos));
    }

    public function test_vendedor_no_puede_asignar_otro_vendedor_ni_vender_en_otra_sucursal(): void
    {
        $this->entry($this->matriz, 5);
        $this->entry($this->centro, 5);

        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'branch_id' => $this->centro->id,
            'seller_id' => $this->vendedorCentro->id,
            'items' => [['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => 1]],
            'payments' => [['payment_method_id' => $this->method('transfer'), 'amount' => 350]],
        ])->assertRedirect();

        $sale = Sale::first();
        $this->assertSame($this->matriz->id, $sale->branch_id); // se fuerza su sucursal
        $this->assertSame($this->vendedor->id, $sale->seller_id); // y su propio usuario
    }

    public function test_cada_sucursal_ve_solo_sus_ventas(): void
    {
        $this->entry($this->matriz, 5);
        $this->entry($this->centro, 5);
        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('cash'), 'amount' => 350]]);
        $this->sell($this->vendedorCentro, 1, [['payment_method_id' => $this->method('cash'), 'amount' => 350]]);

        $saleCentro = Sale::where('branch_id', $this->centro->id)->first();

        $this->actingAs($this->vendedor)->get("/admin/sales/{$saleCentro->id}")->assertForbidden();
        $this->actingAs($this->super)->get("/admin/sales/{$saleCentro->id}")->assertOk();

        $this->actingAs($this->vendedor)->get('/admin/sales')
            ->assertInertia(fn ($page) => $page->where('sales.total', 1));
        $this->actingAs($this->super)->get('/admin/sales')
            ->assertInertia(fn ($page) => $page->where('sales.total', 2));
    }

    public function test_cancelacion_requiere_aprobacion_y_regresa_stock(): void
    {
        $this->entry($this->matriz, 5);
        $this->sell($this->vendedor, 2, [['payment_method_id' => $this->method('cash'), 'amount' => 700]]);
        $sale = Sale::first();

        $this->actingAs($this->vendedor)
            ->post("/admin/sales/{$sale->id}/cancellation", ['reason' => 'Cliente se arrepintió'])
            ->assertRedirect();

        $request = SaleCancellationRequest::first();
        $this->assertSame('pending', $request->status);
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertSame(3, $this->stock($this->matriz, $this->carlos));

        // El vendedor no puede aprobar
        $this->actingAs($this->vendedor)->post("/admin/cancellations/{$request->id}/approve")->assertForbidden();

        $this->actingAs($this->super)->post("/admin/cancellations/{$request->id}/approve")->assertRedirect();

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(5, $this->stock($this->matriz, $this->carlos));
    }

    public function test_traspaso_se_aplica_solo_al_aprobar(): void
    {
        $this->entry($this->matriz, 10);

        $this->actingAs($this->vendedor)
            ->post('/admin/transfers', ['to_branch_id' => $this->centro->id, 'items' => [['product_id' => $this->carlos->id, 'quantity' => 4]]])
            ->assertForbidden(); // el vendedor no tiene transfers.create

        $encargado = $this->user('encargado', $this->matriz->id);

        $this->actingAs($encargado)
            ->post('/admin/transfers', ['to_branch_id' => $this->centro->id, 'items' => [['product_id' => $this->carlos->id, 'quantity' => 4]]])
            ->assertRedirect();

        $transfer = StockTransfer::first();
        $this->assertSame('pending', $transfer->status);
        $this->assertSame(10, $this->stock($this->matriz, $this->carlos));

        $this->actingAs($encargado)->post("/admin/transfers/{$transfer->id}/approve")->assertForbidden();
        $this->actingAs($this->super)->post("/admin/transfers/{$transfer->id}/approve")->assertRedirect();

        $this->assertSame('approved', $transfer->fresh()->status);
        $this->assertSame(6, $this->stock($this->matriz, $this->carlos));
        $this->assertSame(4, $this->stock($this->centro, $this->carlos));
    }

    public function test_traspasos_requieren_mas_de_una_sucursal(): void
    {
        $this->centro->update(['is_active' => false]);

        $this->actingAs($this->super)->get('/admin/transfers/create')->assertRedirect('/admin/transfers');
        $this->actingAs($this->super)
            ->post('/admin/transfers', ['to_branch_id' => $this->centro->id, 'items' => [['product_id' => $this->carlos->id, 'quantity' => 1]]])
            ->assertRedirect('/admin/transfers');
        $this->assertDatabaseCount('stock_transfers', 0);

        $routes = collect(app(MenuComposer::class)->getMenus())
            ->flatMap(fn ($m) => $m->is_submenu ? $m->links->pluck('route') : [$m->route]);
        $this->assertNotContains('admin.transfers.index', $routes);
    }

    public function test_cierre_diario_separa_formas_de_pago_y_bloquea_ventas(): void
    {
        $this->entry($this->matriz, 10);
        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('cash'), 'amount' => 350]]);
        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('card'), 'amount' => 350, 'reference' => 'AUT123456']]);
        $this->sell($this->vendedor, 2, [
            ['payment_method_id' => $this->method('transfer'), 'amount' => 500],
            ['payment_method_id' => $this->method('cash'), 'amount' => 200],
        ]);

        $this->actingAs($this->vendedor)->get('/admin/closings/create')->assertOk();

        $this->actingAs($this->vendedor)->post('/admin/closings', [
            'date' => today()->toDateString(),
            'opening_cash' => 500,
            'cash_counted' => 1040,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $closing = CashClosing::first();
        $this->assertEquals(1400, $closing->total_sales);
        $this->assertEquals(550, $closing->cash_total);
        $this->assertEquals(350, $closing->card_total);
        $this->assertEquals(500, $closing->transfer_total);
        $this->assertEquals(1050, $closing->cash_expected);
        $this->assertEquals(-10, $closing->difference);
        $this->assertSame(4, $closing->items_count);
        $this->assertSame(3, Sale::whereNotNull('cash_closing_id')->count());
        $this->assertSame(4, $closing->seller_totals[0]['items_count']);

        // PDF del cierre
        $pdf = $this->actingAs($this->vendedor)->get("/admin/closings/{$closing->id}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($this->vendedorCentro)->get("/admin/closings/{$closing->id}/pdf")->assertForbidden();

        // Día cerrado: no más ventas
        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('cash'), 'amount' => 350]])
            ->assertSessionHasErrors('sale');

        // Reabrir solo SuperAdmin
        $this->actingAs($this->vendedor)->delete("/admin/closings/{$closing->id}")->assertForbidden();
        $this->actingAs($this->super)->delete("/admin/closings/{$closing->id}")->assertRedirect();
        $this->assertSame(0, CashClosing::count());
    }

    public function test_todas_las_pantallas_cargan(): void
    {
        $this->entry($this->matriz, 3);
        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('cash'), 'amount' => 350]]);
        $sale = Sale::first();

        foreach (['/admin/dashboard', '/admin/pos', '/admin/sales', "/admin/sales/{$sale->id}", "/admin/sales/{$sale->id}/ticket",
            '/admin/cancellations', '/admin/closings', '/admin/closings/create', '/admin/inventory', '/admin/inventory/movements',
            '/admin/inventory/entry', '/admin/transfers', '/admin/transfers/create', '/admin/reports/export', '/admin/dashboard?from=2026-12-01&to=2026-12-31',
            '/admin/products', '/admin/products/create', '/admin/inventario-fragancias', '/admin/fragancias/create', "/admin/products/{$this->carlos->id}/edit", '/admin/users', '/admin/users/create', '/admin/branches'] as $url) {
            $this->actingAs($this->super)->get($url)->assertOk();
        }

        foreach (['/admin/dashboard', '/admin/pos', '/admin/sales', '/admin/inventory', '/admin/closings'] as $url) {
            $this->actingAs($this->vendedor)->get($url)->assertOk();
        }

        $this->actingAs($this->vendedor)->get('/admin/reports/export')->assertForbidden();
        $this->actingAs($this->vendedor)->get('/admin/reports/pdf')->assertForbidden();
        $this->actingAs($this->vendedor)->get('/admin/users')->assertForbidden();
    }

    public function test_pdfs_de_reportes_y_de_venta(): void
    {
        $this->entry($this->matriz, 3);
        $this->sell($this->vendedor, 2, [['payment_method_id' => $this->method('cash'), 'amount' => 700]]);
        $sale = Sale::first();
        $today = today()->toDateString();

        foreach ([
            "/admin/reports/pdf?type=sellers&from={$today}&to={$today}",
            "/admin/reports/pdf?type=sellers&from={$today}&to={$today}&seller_id={$this->vendedor->id}",
            "/admin/reports/pdf?type=products&from={$today}&to={$today}",
            "/admin/reports/pdf?type=products&product_id={$this->carlos->id}",
            "/admin/sales/{$sale->id}/pdf",
        ] as $url) {
            $response = $this->actingAs($this->super)->get($url)->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $this->actingAs($this->vendedor)->get("/admin/sales/{$sale->id}/pdf")->assertOk();

        // El Panel concentra los reportes: rango de fechas con gráfica por día.
        $this->actingAs($this->super)->get("/admin/dashboard?from={$today}&to=".today()->addDays(2)->toDateString())
            ->assertInertia(fn ($page) => $page->where('chart.by', 'day')->count('chart.points', 3)
                ->where('totals.sales', 1)->where('bySeller.0.name', $this->vendedor->name)->where('byProduct.0.units', '2'));
        // El vendedor solo ve el día de hoy aunque pida otro rango.
        $this->actingAs($this->vendedor)->get('/admin/dashboard?from=2020-01-01&to=2020-01-31')
            ->assertInertia(fn ($page) => $page->where('filters.from', $today)->where('chart.by', 'hour')->where('totals.sales', 1)->where('canReports', false));
        $this->actingAs($this->vendedorCentro)->get("/admin/sales/{$sale->id}/pdf")->assertForbidden();
    }

    public function test_pdf_de_vendedores_agrupa_por_nota_con_pagos_y_descuento(): void
    {
        $this->entry($this->matriz, 5);
        $this->vendedor->givePermissionTo('sales.discount');
        $line = ['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => 2];

        // Nota 1: 700 con 10 % de descuento y pago combinado. Nota 2: 350 en efectivo.
        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [$line],
            'discount_percent' => 10,
            'payments' => [
                ['payment_method_id' => $this->method('cash'), 'amount' => 130],
                ['payment_method_id' => $this->method('card'), 'amount' => 500, 'reference' => 'V1'],
            ],
        ])->assertSessionHasNoErrors();
        $this->sell($this->vendedor, 1, [['payment_method_id' => $this->method('cash'), 'amount' => 350]])->assertSessionHasNoErrors();

        // Nota 3: solo obsequio, en $0.
        $this->post('/admin/pos', ['items' => [$this->sampleLine()], 'payments' => []])->assertSessionHasNoErrors();

        $data = null;
        \Illuminate\Support\Facades\View::composer('pos.report', function ($view) use (&$data) {
            $data = $view->getData();
        });
        $this->actingAs($this->super)->get('/admin/reports/pdf?type=sellers')->assertOk();

        $notes = $data['sellers'][0]['notes'];
        $this->assertCount(3, $notes);
        $this->assertTrue($notes[2]['lines'][0]['gift']);
        $this->assertEquals(0, $notes[2]['total']);
        $this->assertSame(2, $data['totals']['sales']);
        $this->assertSame(1, $data['totals']['gifts']);
        $this->assertEquals(3, $data['totals']['units']);
        $this->assertEquals(630, $notes[0]['total']);
        $this->assertEquals(70, $notes[0]['discount']);
        $this->assertCount(2, $notes[0]['payments']);
        $this->assertEquals(980, $data['totals']['total']);
        $this->assertEquals([480, 500], $data['payments']->sort()->values()->all());

        // El PDF del cierre trae las mismas notas y cuadran con lo guardado.
        $this->actingAs($this->vendedor)->post('/admin/closings', ['date' => today()->toDateString(), 'opening_cash' => 100, 'cash_counted' => 570])->assertSessionHasNoErrors();
        $closing = CashClosing::first();
        $closingData = null;
        \Illuminate\Support\Facades\View::composer('pos.closing-pdf', function ($view) use (&$closingData) {
            $closingData = $view->getData();
        });
        $this->get("/admin/closings/{$closing->id}/pdf")->assertOk();
        $this->assertCount(3, $closingData['sellers'][0]['notes']);
        $this->assertEquals($closing->total_sales, $closingData['sellers']->sum('total'));
        $this->assertEquals(-10, $closing->difference);
    }

    public function test_usuario_inactivo_no_inicia_sesion(): void
    {
        $this->vendedor->update(['is_active' => false]);

        $this->post('/login', ['username' => $this->vendedor->username, 'password' => 'password'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_ninguna_ruta_del_admin_exige_mas_de_un_permiso(): void
    {
        $offenders = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'admin/'))
            ->filter(fn ($route) => collect($route->gatherMiddleware())
                ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'))
                ->count() !== 1)
            ->map(fn ($route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $offenders);
    }

    public function test_quitar_existencias_capturadas_de_mas(): void
    {
        $matriz = Branch::where('slug', 'matriz')->first();
        $admin = User::factory()->create(['username' => 'u'.uniqid(), 'branch_id' => null, 'is_active' => true]);
        $admin->assignRole('SuperAdmin');
        $product = Product::where('name', 'C. 70ML')->first();
        $stock = fn () => \App\Models\BranchStock::where('branch_id', $matriz->id)->where('product_id', $product->id)->first();
        $post = fn (int $entran, int $quitan) => $this->actingAs($admin)->post('/admin/inventory/entry', [
            'branch_id' => $matriz->id, 'type' => 'entrada',
            'items' => [['product_id' => $product->id, 'quantity' => $entran, 'remove' => $quitan]],
        ]);

        $antes = (int) $stock()?->stock;
        $post(10, 0)->assertSessionHasNoErrors();

        // Se quitan sin exigir motivo, también en la misma captura que una entrada.
        $post(0, 4)->assertSessionHasNoErrors();
        $post(1, 3)->assertSessionHasNoErrors();
        $this->assertSame($antes + 4, $stock()->stock);
        $this->assertDatabaseHas('inventory_movements', ['product_id' => $product->id, 'type' => 'ajuste', 'quantity' => -4]);

        // No deja quitar más de lo que hay.
        $post(0, $antes + 5)->assertSessionHasErrors('items');
        $this->assertSame($antes + 4, $stock()->stock);
    }

    public function test_descuento_en_porcentaje(): void
    {
        $this->entry($this->matriz, 10);
        $this->vendedor->givePermissionTo('sales.discount');
        $sell = fn (User $user, float $percent, float $pay) => $this->actingAs($user)->post('/admin/pos', [
            'branch_id' => $this->matriz->id,
            'items' => [['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => 1]],
            'discount_percent' => $percent,
            'payments' => $pay > 0 ? [['payment_method_id' => $this->method('cash'), 'amount' => $pay]] : [],
        ]);

        // 10% de $350 = $35 (no $10).
        $sell($this->vendedor, 10, 315)->assertSessionHasNoErrors();
        $sale = Sale::latest('id')->first();
        $this->assertEquals([350, 35, 315], [$sale->subtotal, $sale->discount, $sale->total]);

        // Medio centavo: 10% de $350.05 = $35.005 -> $35.01.
        $this->carlos->update(['price' => 350.05]);
        $sell($this->vendedor, 10, 315.04)->assertSessionHasNoErrors();
        $this->assertEquals(35.01, Sale::latest('id')->first()->discount);

        $sell($this->vendedor, 100, 0)->assertSessionHasNoErrors();
        $this->assertEquals(0, Sale::latest('id')->first()->total);

        $sell($this->vendedor, 101, 1)->assertSessionHasErrors('discount_percent');
        $sell($this->vendedor, -1, 1)->assertSessionHasErrors('discount_percent');

        // Sin permiso el descuento no se aplica: pagar de menos se rechaza.
        $sinPermiso = $this->user('vendedor', $this->matriz->id);
        if (! $sinPermiso->can('sales.discount')) {
            $sell($sinPermiso, 10, 315.04)->assertSessionHasErrors('sale');
        }
        $this->assertSame(3, Sale::count());
    }
}
