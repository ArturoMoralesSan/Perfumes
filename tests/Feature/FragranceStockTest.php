<?php

namespace Tests\Feature;

use App\Models\Aroma;
use App\Models\Branch;
use App\Models\FragranceBottle;
use App\Models\FragranceMovement;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\User;
use App\Services\FragranceStockService;
use Database\Seeders\AromaSeeder;
use Database\Seeders\FragranceInventorySeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\PerfumeCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FragranceStockTest extends TestCase
{
    use RefreshDatabase;

    private Branch $matriz;

    private User $super;

    private User $vendedor;

    private Aroma $eros;

    private Product $relleno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, PaymentMethodSeeder::class, PerfumeCatalogSeeder::class, AromaSeeder::class]);

        $this->matriz = Branch::where('slug', 'matriz')->first();
        $this->super = $this->user('SuperAdmin', null);
        $this->vendedor = $this->user('vendedor', $this->matriz->id);
        $this->eros = Aroma::where('code', 'M1092')->first();

        // Un relleno lleva 20 g de fragancia.
        $this->relleno = Product::where('name', 'RELLENO 30ML')->first();
        $this->relleno->update(['price' => 135, 'fragrance_grams' => 20]);
    }

    private function user(string $role, ?int $branchId): User
    {
        $user = User::factory()->create(['username' => 'u'.uniqid(), 'branch_id' => $branchId, 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function bottle(float $grams, string $location = 'nuevos'): FragranceBottle
    {
        return DB::transaction(fn () => app(FragranceStockService::class)
            ->addBottle($this->matriz->id, $this->eros->id, $location, $grams, null, $this->super->id));
    }

    private function sell(Product $product, int $qty, float $amount)
    {
        return $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [['product_id' => $product->id, 'aroma_id' => $this->eros->id, 'quantity' => $qty]],
            'payments' => [['payment_method_id' => PaymentMethod::where('code', 'cash')->value('id'), 'amount' => $amount]],
        ]);
    }

    private function grams(): float
    {
        return (float) FragranceBottle::where('branch_id', $this->matriz->id)->where('aroma_id', $this->eros->id)->sum('grams');
    }

    public function test_relleno_descuenta_gramos_del_frasco(): void
    {
        $bottle = $this->bottle(30);

        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();

        $this->assertEquals(10, $bottle->fresh()->grams);
        $this->assertEquals(20, Sale::first()->items->first()->fragrance_grams);
        $this->assertSame(1, FragranceMovement::where('type', 'venta')->count());
    }

    public function test_no_se_puede_rellenar_sin_gramos_suficientes(): void
    {
        $this->bottle(30);
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors(); // quedan 10 g

        $this->sell($this->relleno, 1, 135)->assertSessionHasErrors('sale');

        $this->assertStringContainsString('falta de stock', session('errors')->first('sale'));
        $this->assertSame(1, Sale::count());
        $this->assertEquals(10, $this->grams());
    }

    public function test_frasco_con_cero_gramos_no_deja_rellenar(): void
    {
        $this->bottle(0);

        $this->sell($this->relleno, 1, 135)->assertSessionHasErrors('sale');
        $this->assertSame(0, Sale::count());
    }

    public function test_un_relleno_puede_tomar_de_dos_frascos_empezando_por_el_abierto(): void
    {
        $abierto = $this->bottle(8);
        $lleno = $this->bottle(30);

        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();

        $this->assertEquals(0, $abierto->fresh()->grams);
        $this->assertEquals(18, $lleno->fresh()->grams);
    }

    public function test_descuenta_primero_del_frasco_en_uso_y_luego_de_los_demas(): void
    {
        $otro = $this->bottle(8, 'centro');
        $lleno = $this->bottle(50, 'nuevos');
        $enUso = $this->bottle(30, 'en_uso');

        // Alcanza con el que está en uso, aunque otro tenga menos gramos.
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertEquals([10, 8, 50], [$enUso->fresh()->grams, $otro->fresh()->grams, $lleno->fresh()->grams]);

        // Ya no alcanza: se termina el que está en uso y se completa con los demás.
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertEquals([0, 0, 48], [$enUso->fresh()->grams, $otro->fresh()->grams, $lleno->fresh()->grams]);
    }

    public function test_gramos_extras_descuentan_la_cantidad_vendida(): void
    {
        $this->bottle(30);
        $gramos = Product::where('unit', 'g')->first();

        $this->sell($gramos, 5, 70)->assertSessionHasNoErrors();

        $this->assertEquals(25, $this->grams());
    }

    public function test_c120_no_se_rellena_con_menos_gramos_de_los_que_lleva(): void
    {
        $this->bottle(15);
        $c120 = Product::where('name', 'C. 120ML')->first();
        $c120->update(['price' => 385, 'fragrance_grams' => 40, 'track_stock' => false]);

        $this->sell($c120, 1, 385)->assertSessionHasErrors('sale');
        $this->assertStringContainsString('hay 15 g y se necesitan 40 g', session('errors')->first('sale'));
        $this->assertSame(0, Sale::count());
    }

    public function test_rellenable_sin_gramos_capturados_no_se_vende(): void
    {
        $this->bottle(30);
        $carlos = Product::where('name', 'C. 70ML')->first();
        $carlos->update(['price' => 350, 'fragrance_grams' => 0, 'track_stock' => false]);

        $this->sell($carlos, 1, 350)->assertSessionHasErrors('sale');
        $this->assertStringContainsString('Faltan los gramos de fragancia', session('errors')->first('sale'));
        $this->assertEquals(30, $this->grams());
    }

    public function test_producto_rellenable_exige_gramos_al_guardar(): void
    {
        $c120 = Product::where('name', 'C. 120ML')->first();
        $data = ['name' => 'C. 120ML', 'unit' => 'pza', 'price' => 385, 'min_stock' => 0, 'is_refillable' => true, 'track_stock' => true, 'is_active' => true];

        $this->actingAs($this->super)->put("/admin/products/{$c120->id}", [...$data, 'fragrance_grams' => 0])->assertSessionHasErrors('fragrance_grams');
        $this->actingAs($this->super)->put("/admin/products/{$c120->id}", [...$data, 'fragrance_grams' => 40])->assertSessionHasNoErrors();
        $this->assertEquals(40, $c120->fresh()->fragrance_grams);

        // Un producto cerrado no necesita gramos.
        $crema = Product::where('name', 'CREMA MANOS')->first();
        $this->actingAs($this->super)->put("/admin/products/{$crema->id}", [...$data, 'name' => 'CREMA MANOS', 'is_refillable' => false, 'fragrance_grams' => null])->assertSessionHasNoErrors();
    }

    public function test_cancelacion_regresa_los_gramos(): void
    {
        $abierto = $this->bottle(8);
        $lleno = $this->bottle(30);
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $sale = Sale::first();

        $this->actingAs($this->vendedor)->post("/admin/sales/{$sale->id}/cancellation", ['reason' => 'Error'])->assertRedirect();
        $this->actingAs($this->super)->post('/admin/cancellations/'.SaleCancellationRequest::first()->id.'/approve')->assertRedirect();

        $this->assertEquals(8, $abierto->fresh()->grams);
        $this->assertEquals(30, $lleno->fresh()->grams);
    }

    public function test_vendedor_no_puede_editar_frascos(): void
    {
        $bottle = $this->bottle(10);

        $this->actingAs($this->vendedor)->put("/admin/fragancias/{$this->eros->id}", [
            'code' => 'M1092', 'name' => 'EROS', 'gender' => 'M', 'is_active' => true,
            'bottles' => [['id' => $bottle->id, 'location' => 'centro', 'grams' => 99]],
        ])->assertForbidden();

        $this->assertEquals(10, $bottle->fresh()->grams);
    }

    public function test_importa_la_hoja_del_excel_una_sola_vez(): void
    {
        $this->seed(FragranceInventorySeeder::class);

        $this->assertSame(268, FragranceBottle::count());
        $this->assertSame(158, FragranceBottle::distinct('aroma_id')->count('aroma_id')); // con al menos un frasco
        $codes = collect(json_decode(file_get_contents(database_path('seeders/data/inventario-fragancias.json')), true))->pluck(0);
        $this->assertSame(221, Aroma::whereIn('code', $codes)->count()); // todas las claves del Excel existen
        $this->assertSame('POISON', Aroma::where('code', 'F16')->value('name'));
        // AMARIGE: 1 en Centro y 1 en Pizeta Walmart.
        $amarige = Aroma::where('code', 'F142')->value('id');
        $this->assertSame(['centro', 'pizeta_super'], FragranceBottle::where('aroma_id', $amarige)->orderBy('location')->pluck('location')->all());

        $this->seed(FragranceInventorySeeder::class);
        $this->assertSame(268, FragranceBottle::count());
    }

    public function test_una_sola_pantalla_de_fragancias_con_alta_edicion_y_baja(): void
    {
        $this->actingAs($this->super)->post('/admin/fragancias', ['code' => 'F9999', 'name' => 'nueva', 'gender' => 'F', 'is_active' => true])
            ->assertRedirect('/admin/inventario-fragancias?search=F9999');
        $nueva = Aroma::where('code', 'F9999')->first();
        $this->assertSame('NUEVA', $nueva->name);

        $this->actingAs($this->super)->get('/admin/inventario-fragancias?search=F9999')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/pos/fragrances/Index')->where('rows.0.code', 'F9999')->where('canCreateAroma', true));

        // Con frascos no se borra: se desactiva.
        $this->bottle(10);
        $this->actingAs($this->super)->delete("/admin/fragancias/{$this->eros->id}")->assertRedirect('/admin/inventario-fragancias');
        $this->assertFalse($this->eros->fresh()->is_active);

        // Sin ventas ni frascos sí se elimina.
        $this->actingAs($this->super)->delete("/admin/fragancias/{$nueva->id}")->assertRedirect();
        $this->assertNull($nueva->fresh());

        $this->actingAs($this->super)->get('/admin/inventario-fragancias?show=inactive')->assertOk();
    }

    public function test_crear_y_editar_fragancia_con_frascos_y_gramos(): void
    {
        $this->actingAs($this->super)->post('/admin/fragancias', [
            'code' => 'M9998', 'name' => 'prueba', 'gender' => 'M', 'is_active' => true,
            'branch_id' => $this->matriz->id,
            'bottles' => [
                ['location' => 'centro', 'grams' => 30, 'notes' => 'estante 2'],
                ['location' => 'nuevos', 'grams' => 12.5],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $aroma = Aroma::where('code', 'M9998')->first();
        $bottles = FragranceBottle::where('aroma_id', $aroma->id)->orderBy('id')->get();
        $this->assertSame(['centro', 'nuevos'], $bottles->pluck('location')->all());
        $this->assertEquals(42.5, $bottles->sum('grams'));
        $this->assertSame('estante 2', $bottles[0]->notes);

        $this->actingAs($this->super)->get("/admin/fragancias/{$aroma->id}/edit")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('bottles', 2)->where('canBottles', true));

        // Editar: ajusta el primero, da de baja el segundo y agrega uno.
        $this->actingAs($this->super)->put("/admin/fragancias/{$aroma->id}", [
            'code' => 'M9998', 'name' => 'prueba', 'gender' => 'M', 'is_active' => true,
            'branch_id' => $this->matriz->id,
            'bottles' => [
                ['id' => $bottles[0]->id, 'location' => 'en_uso', 'grams' => 25],
                ['id' => $bottles[1]->id, 'location' => 'nuevos', 'grams' => 12.5, 'remove' => true],
                ['location' => 'viejos', 'grams' => 8],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertEquals(25, $bottles[0]->fresh()->grams);
        $this->assertSame('en_uso', $bottles[0]->fresh()->location);
        $this->actingAs($this->super)->get('/admin/inventario-fragancias?search=M9998')
            ->assertInertia(fn (Assert $page) => $page->where('locations.en_uso', 'En uso')->where('rows.0.by_location.en_uso', 1));
        $this->assertNull($bottles[1]->fresh());
        $this->assertEquals(33, FragranceBottle::where('aroma_id', $aroma->id)->sum('grams'));
        $this->assertSame(1, FragranceMovement::where('aroma_id', $aroma->id)->where('type', 'baja')->count());
    }

    public function test_pantallas_cargan(): void
    {
        $this->bottle(30);
        $this->sell($this->relleno, 1, 135);

        foreach (['/admin/inventario-fragancias', '/admin/inventario-fragancias?show=pending', '/admin/inventario-fragancias/movimientos'] as $url) {
            $this->actingAs($this->super)->get($url)->assertOk();
        }

        $this->actingAs($this->vendedor)->get('/admin/inventario-fragancias')->assertOk();
        $this->actingAs($this->vendedor)->get('/admin/inventario-fragancias/movimientos')->assertForbidden();
    }
}
