<?php

namespace Tests\Feature;

use App\Models\Aroma;
use App\Models\Branch;
use App\Models\FragranceBottle;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\StockTransfer;
use App\Models\User;
use Database\Seeders\AromaSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\PerfumeCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $matriz;

    private User $super;

    private User $encargado;

    private User $vendedor;

    private Product $carlos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, PaymentMethodSeeder::class, PerfumeCatalogSeeder::class, AromaSeeder::class]);

        $this->matriz = Branch::where('slug', 'matriz')->first();
        // Stock de fragancia para poder vender con EROS.
        FragranceBottle::create(['branch_id' => $this->matriz->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'location' => 'nuevos', 'grams' => 1000]);
        $this->super = $this->user('SuperAdmin', null);
        $this->encargado = $this->user('encargado', $this->matriz->id);
        $this->vendedor = $this->user('vendedor', $this->matriz->id);

        $this->carlos = Product::where('name', 'C. 70ML')->first();
        $this->carlos->update(['price' => 100, 'min_stock' => 3, 'fragrance_grams' => 20]);

        $this->actingAs($this->super)->post('/admin/inventory/entry', [
            'branch_id' => $this->matriz->id,
            'type' => 'entrada',
            'items' => [['product_id' => $this->carlos->id, 'quantity' => 5]],
        ])->assertRedirect();
    }

    private function user(string $role, ?int $branchId): User
    {
        $user = User::factory()->create(['username' => 'u'.uniqid(), 'branch_id' => $branchId, 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function sell(int $qty): void
    {
        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [['product_id' => $this->carlos->id, 'aroma_id' => Aroma::where('code', 'M1092')->value('id'), 'quantity' => $qty]],
            'payments' => [['payment_method_id' => PaymentMethod::where('code', 'cash')->value('id'), 'amount' => 100 * $qty]],
            'cash_received' => 100 * $qty,
        ])->assertSessionHasNoErrors();
    }

    public function test_venta_que_llega_al_minimo_avisa_una_sola_vez(): void
    {
        $this->sell(1); // 5 -> 4: sin aviso
        $this->assertSame(0, $this->super->notifications()->count());

        $this->sell(1); // 4 -> 3: cruza el mínimo
        $this->assertSame(1, $this->super->notifications()->where('type', 'low_stock')->count());
        $this->assertSame(1, $this->encargado->notifications()->where('type', 'low_stock')->count());
        $this->assertSame(0, $this->vendedor->notifications()->count());

        $this->sell(1); // 3 -> 2: sigue bajo, no repite
        $this->assertSame(1, $this->super->notifications()->count());

        $this->sell(2); // 2 -> 0: agotado
        $this->assertSame(2, $this->super->notifications()->count());
        $this->assertSame(1, $this->super->notifications()->where('data->title', 'Producto agotado')->count());
    }

    public function test_solicitud_de_cancelacion_notifica_y_superadmin_aprueba(): void
    {
        $this->sell(1);
        $sale = Sale::first();

        $this->actingAs($this->vendedor)->post("/admin/sales/{$sale->id}/cancellation", ['reason' => 'Cliente se arrepintió'])
            ->assertSessionHasNoErrors();

        $notification = $this->super->notifications()->where('type', 'cancellation_requested')->first();
        $this->assertNotNull($notification);
        $this->assertSame($sale->folio, $notification->data['folio']);
        $this->assertSame(0, $this->vendedor->notifications()->count());

        // El resumen compartido marca la solicitud como pendiente y permite aprobar.
        $this->actingAs($this->super)->get('/admin/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('notifications.canApprove', true)
                ->where('notifications.items.0.data.request_status', 'pending'));

        $request = SaleCancellationRequest::first();
        $this->actingAs($this->super)->post("/admin/cancellations/{$request->id}/approve")->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame('cancelled', $sale->fresh()->status);

        $reply = $this->vendedor->notifications()->where('type', 'cancellation_reviewed')->first();
        $this->assertSame('approved', $reply->data['status']);
    }

    public function test_marcar_leidas(): void
    {
        $this->sell(2);
        $n = $this->super->notifications()->first();

        $this->actingAs($this->super)->post("/admin/notifications/{$n->id}/read", ['go' => 1])
            ->assertRedirect($n->data['url']);
        $this->assertNotNull($n->fresh()->read_at);

        $this->sell(3);
        $this->actingAs($this->super)->post('/admin/notifications/read-all')->assertRedirect();
        $this->assertSame(0, $this->super->unreadNotifications()->count());

        // No puede leer notificaciones ajenas.
        $this->actingAs($this->vendedor)->post("/admin/notifications/{$n->id}/read")->assertNotFound();
    }

    private function requestTransfer(Branch $to): void
    {
        $this->actingAs($this->encargado)->post('/admin/transfers', [
            'to_branch_id' => $to->id,
            'items' => [['product_id' => $this->carlos->id, 'quantity' => 1]],
        ]);
    }

    public function test_con_una_sola_sucursal_no_hay_avisos_de_traspasos(): void
    {
        $otra = Branch::create([
            'name' => 'Centro', 'slug' => 'centro', 'code' => 'CEN', 'is_active' => false,
            'street' => 'X', 'exterior_number' => '1', 'neighborhood' => 'Centro',
            'postal_code' => '34000', 'city' => 'Durango', 'state' => 'Durango',
        ]);

        $this->requestTransfer($otra);

        $this->assertSame(0, StockTransfer::count());
        $this->assertSame(0, $this->super->notifications()->where('type', 'like', 'transfer%')->count());

        $this->actingAs($this->super)->get('/admin/dashboard')
            ->assertInertia(fn ($page) => $page->where('notifications.canApproveTransfers', false));
    }

    public function test_traspaso_notifica_y_superadmin_aprueba(): void
    {
        $centro = Branch::create([
            'name' => 'Centro', 'slug' => 'centro', 'code' => 'CEN',
            'street' => 'X', 'exterior_number' => '1', 'neighborhood' => 'Centro',
            'postal_code' => '34000', 'city' => 'Durango', 'state' => 'Durango',
        ]);
        $encargadoCentro = $this->user('encargado', $centro->id);

        $this->requestTransfer($centro);
        $transfer = StockTransfer::firstOrFail();

        $notification = $this->super->notifications()->where('type', 'transfer_requested')->first();
        $this->assertNotNull($notification);
        $this->assertSame($transfer->folio, $notification->data['folio']);

        $this->actingAs($this->super)->get('/admin/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('notifications.canApproveTransfers', true)
                ->where('notifications.items.0.data.request_status', 'pending'));

        $this->actingAs($this->super)->post("/admin/transfers/{$transfer->id}/approve")->assertRedirect();

        $this->assertSame('approved', $transfer->fresh()->status);
        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame('approved', $this->encargado->notifications()->where('type', 'transfer_reviewed')->first()->data['status']);
        $this->assertSame(1, $encargadoCentro->notifications()->where('type', 'transfer_reviewed')->count());
    }
}
