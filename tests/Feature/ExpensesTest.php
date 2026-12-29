<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashClosing;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Link;
use App\Models\Menu;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\PerfumeCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ExpensesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $matriz;

    private Branch $centro;

    private User $super;

    private User $encargado;

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, PaymentMethodSeeder::class, PerfumeCatalogSeeder::class]);

        $this->matriz = Branch::where('slug', 'matriz')->first();
        $this->centro = Branch::create([
            'name' => 'Centro', 'slug' => 'centro', 'code' => 'CEN', 'street' => 'X', 'exterior_number' => '1',
            'neighborhood' => 'Centro', 'postal_code' => '34000', 'city' => 'Durango', 'state' => 'Durango',
        ]);
        $this->super = $this->user('SuperAdmin', null);
        $this->encargado = $this->user('encargado', $this->matriz->id);
        $this->vendedor = $this->user('vendedor', $this->matriz->id);
    }

    private function user(string $role, ?int $branchId): User
    {
        $user = User::factory()->create(['username' => 'u'.uniqid(), 'branch_id' => $branchId, 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function sale(float $total, string $method = 'cash', string $status = 'completed', $at = null, ?Branch $branch = null): void
    {
        $sale = new Sale;
        $sale->forceFill([
            'folio' => 'T'.uniqid(), 'branch_id' => ($branch ?? $this->matriz)->id, 'seller_id' => $this->vendedor->id,
            'subtotal' => $total, 'total' => $total, 'status' => $status, 'sold_at' => $at ?? now(),
        ])->save();
        $sale->payments()->create(['payment_method_id' => PaymentMethod::where('code', $method)->value('id'), 'amount' => $total]);
    }

    private function data(float $amount, array $extra = []): array
    {
        return ['branch_id' => $this->matriz->id, 'expense_type_id' => ExpenseType::first()->id, 'amount' => $amount, 'person_name' => 'Papelería Lupita', ...$extra];
    }

    private function expense(float $amount, ?string $date = null, ?Branch $branch = null): Expense
    {
        return Expense::create([...$this->data($amount), 'branch_id' => ($branch ?? $this->matriz)->id, 'date' => $date ?? today()->toDateString()]);
    }

    public function test_registrar_editar_y_eliminar_segun_el_rol(): void
    {
        $this->actingAs($this->vendedor)->get('/admin/expenses/create')->assertOk();
        // La fecha siempre es hoy, aunque se mande otra.
        $this->post('/admin/expenses', $this->data(80, ['date' => '2020-01-01']))->assertRedirect('/admin/expenses')->assertSessionHasNoErrors();
        $expense = Expense::first();
        $this->assertSame(today()->toDateString(), $expense->date->toDateString());
        $this->assertSame($this->vendedor->id, $expense->user_id);

        $this->post('/admin/expenses', $this->data(0))->assertSessionHasErrors('amount');
        $this->post('/admin/expenses', $this->data(50, ['branch_id' => $this->centro->id]))->assertForbidden();
        $this->put("/admin/expenses/{$expense->id}", $this->data(90))->assertForbidden();
        $this->delete("/admin/expenses/{$expense->id}")->assertForbidden();
        $this->get('/admin/expense-types')->assertForbidden();

        $this->actingAs($this->encargado)->put("/admin/expenses/{$expense->id}", $this->data(90))->assertSessionHasNoErrors();
        $this->assertEquals(90, $expense->fresh()->amount);
        $this->get("/admin/expenses/{$this->expense(10, null, $this->centro)->id}/edit")->assertForbidden();
        $this->get('/admin/expenses')->assertOk()->assertInertia(fn ($p) => $p->where('expenses.total', 1)->where('total', 90));

        $this->actingAs($this->super)->delete("/admin/expenses/{$expense->id}")->assertSessionHasNoErrors();
        $this->assertNull($expense->fresh());
    }

    public function test_el_cierre_resta_los_gastos_y_bloquea_el_dia(): void
    {
        $this->sale(500);
        $this->sale(300, 'card');
        $expense = $this->expense(120);
        $this->expense(999, null, $this->centro);
        $this->expense(777, today()->subDay()->toDateString());

        $this->actingAs($this->vendedor)->get('/admin/closings/create')
            ->assertInertia(fn ($p) => $p->where('summary.expenses_total', 120)->count('summary.expenses', 1));
        $this->post('/admin/closings', ['date' => today()->toDateString(), 'opening_cash' => 100, 'cash_counted' => 480])->assertSessionHasNoErrors();

        $closing = CashClosing::first();
        $this->assertEquals(120, $closing->expenses_total);
        $this->assertEquals(480, $closing->cash_expected);
        $this->assertEquals(0, $closing->difference);
        $this->get("/admin/closings/{$closing->id}")->assertInertia(fn ($p) => $p->count('expenses', 1)->where('canTicket', true));
        $this->get("/admin/closings/{$closing->id}/pdf")->assertOk();

        $this->post('/admin/expenses', $this->data(10))->assertSessionHasErrors('expense');
        $this->actingAs($this->super)->put("/admin/expenses/{$expense->id}", $this->data(1))->assertSessionHasErrors('expense');
        $this->delete("/admin/expenses/{$expense->id}")->assertSessionHasErrors('expense');
        $this->assertEquals(120, $expense->fresh()->amount);
    }

    public function test_balance_por_dia_y_ticket(): void
    {
        $this->travelTo(today()->startOfMonth()->addDays(10)->setTime(12, 0));
        $ayer = now()->subDay();

        $this->sale(500);
        $this->sale(300, 'card');
        $this->sale(1000, 'cash', 'cancelled');
        $this->sale(200, 'cash', 'completed', $ayer);
        $this->sale(70, 'cash', 'completed', null, $this->centro);
        $this->expense(120);
        $this->expense(250, $ayer->toDateString());

        // Encargado: su sucursal, mes en curso.
        $this->actingAs($this->encargado)->get('/admin/balance')->assertOk()->assertInertia(fn ($p) => $p
            ->count('days', 2)
            ->where('days.0.date', today()->toDateString())
            ->where('days.0.sales', 800)->where('days.0.expenses', 120)->where('days.0.total', 680)->where('days.0.cash_left', 380)
            ->where('days.1.total', -50)
            ->where('totals.sales', 1000)->where('totals.expenses', 370)->where('totals.total', 630));

        $range = "from={$ayer->toDateString()}&to=".today()->toDateString();
        $this->get("/admin/balance/ticket?{$range}")->assertOk()->assertSee($ayer->format('d/m/Y'))->assertSee('-$50.00')->assertSee('$630.00');
        $this->assertStringStartsWith('%PDF', $this->get("/admin/balance/pdf?{$range}")->assertOk()->getContent());

        // Vendedora: solo hoy y solo su sucursal, aunque pida otra cosa.
        $this->actingAs($this->vendedor)->get("/admin/balance?{$range}&branch_id={$this->centro->id}")
            ->assertInertia(fn ($p) => $p->count('days', 1)->where('totals.total', 680));
        $this->get("/admin/balance/ticket?{$range}")->assertOk()
            ->assertSeeInOrder(['Balance del día', 'Matriz', $this->vendedor->name, 'Papelería Lupita', 'Ventas', '$800.00', 'Gastos', '-$120.00', 'Total', '$680.00'])
            ->assertDontSee('-$50.00');

        $this->actingAs($this->super)->get("/admin/balance?{$range}")->assertInertia(fn ($p) => $p->where('totals.sales', 1070));
    }

    public function test_solicitar_cancelar_un_gasto(): void
    {
        $this->sale(500);
        $gasto = $this->expense(120);
        $otro = $this->expense(30);
        $cancel = fn (User $user, Expense $e, string $reason = 'Se capturó dos veces') => $this->actingAs($user)->post("/admin/expenses/{$e->id}/cancellation", ['reason' => $reason]);

        $cancel($this->vendedor, $gasto, 'no')->assertSessionHasErrors('reason');
        $cancel($this->vendedor, $this->expense(5, null, $this->centro))->assertForbidden();
        $cancel($this->vendedor, $gasto)->assertSessionHasNoErrors();
        $cancel($this->vendedor, $gasto)->assertSessionHasErrors('reason');

        // Pendiente: sigue contando y no se puede editar.
        $this->get('/admin/balance')->assertInertia(fn ($p) => $p->where('totals.expenses', 150));
        $this->get('/admin/closings/create')->assertInertia(fn ($p) => $p->where('pendingCancellations', 1));
        $this->actingAs($this->encargado)->put("/admin/expenses/{$gasto->id}", $this->data(1))->assertSessionHasErrors('expense');

        $aviso = $this->super->notifications()->where('type', 'cancellation_requested')->first();
        $this->assertStringContainsString('el gasto de', $aviso->data['message']);
        $this->assertEquals(120, $aviso->data['total']);

        $solicitud = SaleCancellationRequest::first();
        $this->actingAs($this->encargado)->post("/admin/cancellations/{$solicitud->id}/approve")->assertForbidden();
        $this->actingAs($this->super)->get('/admin/cancellations?kind=expenses')->assertInertia(fn ($p) => $p->where('requests.total', 1)->has('requests.data.0.expense.type'));
        $this->get('/admin/cancellations?kind=sales')->assertInertia(fn ($p) => $p->where('requests.total', 0));
        $this->post("/admin/cancellations/{$solicitud->id}/approve")->assertRedirect();

        // Cancelado: queda en la lista, pero ya no cuenta.
        $this->assertNotNull($gasto->fresh()->cancelled_at);
        $this->assertNotNull($aviso->fresh()->read_at);
        $this->assertSame('/admin/expenses', $this->vendedor->notifications()->where('type', 'cancellation_reviewed')->first()->data['url']);
        $this->actingAs($this->vendedor)->get('/admin/expenses')->assertInertia(fn ($p) => $p->where('expenses.total', 2)->where('count', 1)->where('total', 30));
        $this->get('/admin/balance')->assertInertia(fn ($p) => $p->where('totals.expenses', 30)->where('totals.total', 470));

        // Rechazada: sigue vigente y se puede volver a pedir.
        $cancel($this->vendedor, $otro);
        $this->actingAs($this->super)->post('/admin/cancellations/'.SaleCancellationRequest::latest('id')->first()->id.'/reject')->assertRedirect();
        $this->assertNull($otro->fresh()->cancelled_at);

        // Con el día cerrado, el cierre conserva sus números y avisa. El SuperAdmin cancela directo.
        $this->actingAs($this->vendedor)->post('/admin/closings', ['date' => today()->toDateString(), 'opening_cash' => 0, 'cash_counted' => 470])->assertSessionHasNoErrors();
        $cancel($this->super, $otro)->assertSessionHasNoErrors();
        $this->assertNotNull($otro->fresh()->cancelled_at);
        $closing = CashClosing::first();
        $this->assertEquals(30, $closing->expenses_total);
        $this->get("/admin/closings/{$closing->id}")->assertInertia(fn ($p) => $p->where('currentExpenses', 0));
        $this->get("/admin/closings/{$closing->id}/pdf")->assertOk();
    }

    public function test_tipos_de_gasto(): void
    {
        $this->actingAs($this->super)->get('/admin/expense-types')->assertOk();
        $this->post('/admin/expense-types', ['name' => 'Publicidad'])->assertSessionHasNoErrors();
        $this->post('/admin/expense-types', ['name' => 'Publicidad'])->assertSessionHasErrors('name');
        $type = ExpenseType::where('name', 'Publicidad')->first();
        $this->put("/admin/expense-types/{$type->id}", ['name' => 'Anuncios'])->assertSessionHasNoErrors();

        $expense = $this->expense(10);
        $expense->update(['expense_type_id' => $type->id]);
        $this->delete("/admin/expense-types/{$type->id}")->assertSessionHasErrors('name');
        $expense->delete();
        $this->delete("/admin/expense-types/{$type->id}")->assertSessionHasNoErrors();
        $this->assertNull($type->fresh());
    }

    public function test_el_menu_de_gastos_apunta_a_rutas_reales(): void
    {
        $this->seed(MenuSeeder::class);
        $links = Link::where('menu_id', Menu::where('name', 'Gastos')->value('id'))->get();

        $this->assertCount(4, $links);
        $links->each(fn ($l) => $this->assertTrue(Route::has($l->route) && $l->permission_id));
    }
}
