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

        // Ya no alcanza: se termina el que está en uso y se completa con uno nuevo.
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertEquals([0, 8, 40], [$enUso->fresh()->grams, $otro->fresh()->grams, $lleno->fresh()->grams]);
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
        // AMARIGE: 1 en Centro y 1 en Pizeta (pasa a En uso).
        $amarige = Aroma::where('code', 'F142')->value('id');
        $this->assertSame(['centro', 'en_uso'], FragranceBottle::where('aroma_id', $amarige)->orderBy('location')->pluck('location')->all());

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

    public function test_precios_especiales_por_fragancia(): void
    {
        $this->bottle(1000);
        $gramos = Product::where('unit', 'g')->first();
        $gramos->update(['price' => 14]);
        $otra = Aroma::where('code', 'F1283')->first();
        DB::transaction(fn () => app(FragranceStockService::class)->addBottle($this->matriz->id, $otra->id, 'nuevos', 1000, null, $this->super->id));

        $save = fn (User $user, array $prices) => $this->actingAs($user)->put("/admin/fragancias/{$this->eros->id}", [
            'code' => 'M1092', 'name' => 'EROS', 'gender' => 'M', 'is_active' => true, 'prices' => $prices,
        ]);
        $sell = fn (Aroma $aroma, float $pay, bool $gift = false) => $this->actingAs($this->super)->post('/admin/pos', [
            'branch_id' => $this->matriz->id,
            'items' => [
                ['product_id' => $this->relleno->id, 'aroma_id' => $aroma->id, 'quantity' => 1, 'is_gift' => $gift],
                ['product_id' => $gramos->id, 'aroma_id' => $aroma->id, 'quantity' => 2, 'is_gift' => $gift],
            ],
            'payments' => $pay > 0 ? [['payment_method_id' => \App\Models\PaymentMethod::where('code', 'cash')->value('id'), 'amount' => $pay]] : [],
        ]);

        $save($this->super, [['product_id' => $this->relleno->id, 'price' => 290], ['product_id' => $gramos->id, 'price' => 18]])->assertSessionHasNoErrors();
        $this->actingAs($this->super)->get("/admin/fragancias/{$this->eros->id}/edit")
            ->assertInertia(fn (Assert $page) => $page->has('prices', 2)->where('canPrices', true)->has('copyFrom', 0));
        $this->actingAs($this->super)->get("/admin/fragancias/{$otra->id}/edit")
            ->assertInertia(fn (Assert $page) => $page->has('prices', 0)->has('copyFrom', 1)->has('copyFrom.0.prices', 2));

        // Con esa fragancia: 290 + 2 x 18. Con otra, el precio normal: 135 + 2 x 14. De obsequio: $0.
        $sell($this->eros, 163)->assertSessionHasErrors('sale');
        $sell($this->eros, 326)->assertSessionHasNoErrors();
        $sell($otra, 163)->assertSessionHasNoErrors();
        $sell($this->eros, 0, true)->assertSessionHasNoErrors();
        $this->assertEquals([326, 163, 0], \App\Models\Sale::orderBy('id')->pluck('total')->map(fn ($t) => (float) $t)->all());

        // El encargado edita la fragancia, pero no sus precios.
        $encargado = $this->user('encargado', $this->matriz->id);
        $save($encargado, [])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->eros->prices()->count());

        $save($this->super, [['product_id' => $this->relleno->id, 'price' => 0]])->assertSessionHasErrors('prices.0.price');
        $save($this->super, [['product_id' => $gramos->id, 'price' => 18]])->assertSessionHasNoErrors();
        $this->assertSame([$gramos->id], $this->eros->prices()->pluck('product_id')->all());
    }

    public function test_al_terminarse_el_frasco_en_uso_pasa_uno_nuevo_a_en_uso(): void
    {
        $sinPesar = $this->bottle(0, 'nuevos');
        $viejo = $this->bottle(25, 'viejos');
        $nuevo = $this->bottle(100, 'nuevos');
        $enUso = $this->bottle(40, 'en_uso');
        $lugares = fn () => array_map(fn ($b) => $b->fresh()->location, [$enUso, $nuevo, $viejo, $sinPesar]);

        // Todavía le queda: nada se mueve.
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertSame(['en_uso', 'nuevos', 'viejos', 'nuevos'], $lugares());

        // Se vacía justo: entra el nuevo (no el viejo ni el que no tiene gramos capturados).
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertSame(['terminado', 'en_uso', 'viejos', 'nuevos'], $lugares());
        $this->assertSame(2, FragranceMovement::where('type', 'lugar')->count());

        // El terminado no cuenta como frasco ni como pendiente de pesar.
        $this->actingAs($this->super)->get('/admin/inventario-fragancias?search=M1092')
            ->assertInertia(fn (Assert $page) => $page->where('rows.0.count', 3)->where('rows.0.pending', 1)->where('rows.0.by_location.en_uso', 1));

        // Al cancelar esa venta, el frasco recupera sus gramos y vuelve a estar en uso.
        DB::transaction(fn () => app(FragranceStockService::class)->restore(Sale::latest('id')->first()));
        $this->assertEquals(20, $enUso->fresh()->grams);
        $this->assertSame('en_uso', $enUso->fresh()->location);
        $this->assertEquals(100, $nuevo->fresh()->grams);
    }

    public function test_sin_frasco_en_uso_el_que_se_abre_queda_en_uso_y_al_final_no_queda_ninguno(): void
    {
        $bottle = $this->bottle(40, 'viejos');

        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertSame('en_uso', $bottle->fresh()->location);

        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertSame('terminado', $bottle->fresh()->location);
        $this->sell($this->relleno, 1, 135)->assertSessionHasErrors('sale');

        // Un frasco terminado no puede llevar gramos.
        $this->actingAs($this->super)->put("/admin/fragancias/{$this->eros->id}", [
            'code' => 'M1092', 'name' => 'EROS', 'gender' => 'M', 'is_active' => true, 'branch_id' => $this->matriz->id,
            'bottles' => [['id' => $bottle->id, 'location' => 'terminado', 'grams' => 5]],
        ])->assertSessionHasErrors('bottles.0.grams');
    }

    public function test_orden_de_uso_de_los_lugares_lo_define_el_usuario(): void
    {
        $b = [];
        foreach (['viejos', 'centro', 'super', 'nuevos', 'en_uso'] as $lugar) {
            $b[$lugar] = $this->bottle(20, $lugar);
        }
        $enUso = fn () => array_keys(array_filter($b, fn ($x) => $x->fresh()->location === 'en_uso'));

        // Orden inicial: En uso, Nuevos, Al súper…
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertSame(['nuevos'], $enUso());

        // El vendedor no puede cambiarlo; repetidos o incompletos no se aceptan.
        $nuevo = ['viejos', 'centro', 'super', 'nuevos'];
        $url = '/admin/inventario-fragancias/orden';
        $this->actingAs($this->vendedor)->put($url, ['order' => $nuevo])->assertForbidden();
        $this->actingAs($this->super)->put($url, ['order' => ['viejos', 'viejos', 'super', 'nuevos']])->assertSessionHasErrors();
        $this->actingAs($this->super)->put($url, ['order' => ['viejos']])->assertSessionHasErrors('order');
        $this->actingAs($this->super)->put($url, ['order' => $nuevo])->assertSessionHasNoErrors();
        $this->actingAs($this->super)->get('/admin/inventario-fragancias')
            ->assertInertia(fn (Assert $page) => $page->where('locationOrder', ['en_uso', ...$nuevo]));

        // Sigue el orden guardado, uno tras otro.
        foreach (['viejos', 'centro', 'super'] as $siguiente) {
            $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
            $this->assertSame([$siguiente], $enUso());
        }
    }

    public function test_perfumol_se_descuenta_como_una_fragancia_mas(): void
    {
        $perfumol = Aroma::where('gender', Aroma::FIXATIVE)->first();
        $this->bottle(500);
        $data = ['name' => 'RELLENO 30ML', 'unit' => 'pza', 'price' => 135, 'min_stock' => 0, 'is_refillable' => true, 'track_stock' => false, 'is_active' => true, 'fragrance_grams' => 20];
        $save = fn ($g) => $this->actingAs($this->super)->put("/admin/products/{$this->relleno->id}", [...$data, 'perfumol_grams' => $g]);

        // Sin perfumol capturado se vende igual que siempre.
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();

        $save(-1)->assertSessionHasErrors('perfumol_grams');
        $save(10)->assertSessionHasNoErrors();

        // Lleva perfumol y no hay: no se vende ni se descuenta la fragancia.
        $this->sell($this->relleno, 1, 135)->assertSessionHasErrors('sale');
        $this->assertStringContainsString('PERFUMOL', session('errors')->first('sale'));
        $this->assertEquals(480, $this->grams());

        // Sus frascos se capturan en la misma pantalla, como los de cualquier fragancia.
        $this->actingAs($this->super)->get("/admin/fragancias/{$perfumol->id}/edit")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('genders.X', 'Fijador'));
        $this->actingAs($this->super)->put("/admin/fragancias/{$perfumol->id}", [
            'code' => 'FIJ', 'name' => 'PERFUMOL', 'gender' => 'X', 'is_active' => true, 'branch_id' => $this->matriz->id,
            'bottles' => [['location' => 'en_uso', 'grams' => 15], ['location' => 'viejos', 'grams' => 100]],
        ])->assertSessionHasNoErrors();
        [$enUso, $viejo] = FragranceBottle::where('aroma_id', $perfumol->id)->orderBy('id')->get()->all();

        // 2 piezas = 40 g de fragancia y 20 g de perfumol; se termina el frasco en uso y entra el siguiente.
        $this->sell($this->relleno, 2, 270)->assertSessionHasNoErrors();
        $this->assertEquals(440, $this->grams());
        $this->assertEquals([0, 95], [$enUso->fresh()->grams, $viejo->fresh()->grams]);
        $this->assertSame(['terminado', 'en_uso'], [$enUso->fresh()->location, $viejo->fresh()->location]);

        // Los gramos sueltos no llevan perfumol.
        $this->sell(Product::where('unit', 'g')->first(), 5, 70)->assertSessionHasNoErrors();
        $this->assertEquals(95, $viejo->fresh()->grams);

        // Al cancelar regresan los dos.
        DB::transaction(fn () => app(FragranceStockService::class)->restore(Sale::orderByDesc('id')->skip(1)->first()));
        $this->assertEquals([15, 100], [$enUso->fresh()->grams, $viejo->fresh()->grams]);
        $this->assertEquals(475, $this->grams());

        // No se elige al vender, pero sale en Fragancias.
        $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [['product_id' => $this->relleno->id, 'aroma_id' => $perfumol->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('items.0.aroma_id');
        $this->actingAs($this->vendedor)->get('/admin/pos')
            ->assertInertia(fn (Assert $page) => $page->where('aromas', fn ($a) => ! collect($a)->contains('code', 'FIJ')));
        $this->actingAs($this->super)->get('/admin/inventario-fragancias?gender=X')
            ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.code', 'FIJ'));
    }

    public function test_el_usuario_da_de_alta_sus_fijadores(): void
    {
        $this->bottle(500);
        $this->relleno->update(['perfumol_grams' => 10]);
        $nuevo = fn (string $code, string $gender, array $bottles = []) => $this->actingAs($this->super)->post('/admin/fragancias', [
            'code' => $code, 'name' => 'fijador nuevo', 'gender' => $gender, 'is_active' => true, 'branch_id' => $this->matriz->id, 'bottles' => $bottles,
        ]);

        // La clave libre es solo para fijadores.
        $nuevo('FIJ2', 'F')->assertSessionHasErrors('code');
        $nuevo('FIJ2', 'X', [['location' => 'nuevos', 'grams' => 100]])->assertSessionHasNoErrors();
        $fijador = Aroma::where('code', 'FIJ2')->first();

        // Con varios fijadores se usa el que tenga gramos, primero el que está en uso.
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $this->assertEquals(90, FragranceBottle::where('aroma_id', $fijador->id)->sum('grams'));

        // Los inactivos no se usan.
        Aroma::where('gender', Aroma::FIXATIVE)->update(['is_active' => false]);
        $this->sell($this->relleno, 1, 135)->assertSessionHasErrors('sale');
        $this->assertStringContainsString('fijador', session('errors')->first('sale'));
        $this->assertEquals(480, $this->grams());
    }

    public function test_el_siguiente_frasco_pasa_completo_a_en_uso(): void
    {
        $vacio = $this->bottle(0, 'en_uso');
        $nuevos = $this->bottle(720, 'nuevos');
        $viejos = $this->bottle(500, 'viejos');
        $estado = fn () => array_map(fn ($b) => [$b->fresh()->location, (float) $b->fresh()->grams], [$vacio, $nuevos, $viejos]);

        // Al guardar con el de uso en 0 g, entra el siguiente con todos sus gramos sin esperar una venta.
        $this->actingAs($this->super)->put("/admin/fragancias/{$this->eros->id}", [
            'code' => 'M1092', 'name' => 'EROS', 'gender' => 'M', 'is_active' => true, 'branch_id' => $this->matriz->id,
            'bottles' => [
                ['id' => $vacio->id, 'location' => 'en_uso', 'grams' => 0],
                ['id' => $nuevos->id, 'location' => 'nuevos', 'grams' => 720],
                ['id' => $viejos->id, 'location' => 'viejos', 'grams' => 500],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame([['terminado', 0.0], ['en_uso', 720.0], ['viejos', 500.0]], $estado());

        // Al terminarlo vendiendo (37 rellenos de 20 g = 740 g) entra el otro, también completo.
        $this->sell($this->relleno, 37, 4995)->assertSessionHasNoErrors();
        $this->assertSame([['terminado', 0.0], ['terminado', 0.0], ['en_uso', 480.0]], $estado());
        $this->assertSame(3, FragranceBottle::where('aroma_id', $this->eros->id)->count());

        // Al cancelar no se pierden gramos.
        DB::transaction(fn () => app(FragranceStockService::class)->restore(Sale::latest('id')->first()));
        $this->assertEquals(1220, $this->grams());
    }

    public function test_al_dejar_en_cero_un_frasco_pesado_pasa_a_terminado(): void
    {
        $enUso = $this->bottle(10.9, 'en_uso');
        $nuevos = $this->bottle(700, 'nuevos');
        $sinPesar = $this->bottle(0, 'viejos');
        $guardar = fn (array $bottles) => $this->actingAs($this->super)->put("/admin/fragancias/{$this->eros->id}", [
            'code' => 'M1092', 'name' => 'EROS', 'gender' => 'M', 'is_active' => true, 'branch_id' => $this->matriz->id, 'bottles' => $bottles,
        ])->assertSessionHasNoErrors();

        // Se pasan a mano todos los gramos al que está en uso: el otro se terminó; el que nunca se ha pesado no.
        $guardar([
            ['id' => $enUso->id, 'location' => 'en_uso', 'grams' => 710.9],
            ['id' => $nuevos->id, 'location' => 'nuevos', 'grams' => 0],
            ['id' => $sinPesar->id, 'location' => 'viejos', 'grams' => 0],
        ]);
        $this->assertSame(['en_uso', 'terminado', 'viejos'], [$enUso->fresh()->location, $nuevos->fresh()->location, $sinPesar->fresh()->location]);
        $this->assertEquals(710.9, $this->grams());

        // El que está en uso se deja en 0 g: se termina y entra el siguiente.
        $guardar([
            ['id' => $enUso->id, 'location' => 'en_uso', 'grams' => 0],
            ['id' => $sinPesar->id, 'location' => 'viejos', 'grams' => 100],
        ]);
        $this->assertSame(['terminado', 'en_uso'], [$enUso->fresh()->location, $sinPesar->fresh()->location]);
    }

    public function test_los_pdf_llevan_la_clave_y_el_nombre_de_la_fragancia(): void
    {
        $this->bottle(200, 'en_uso');
        $this->sell($this->relleno, 1, 135)->assertSessionHasNoErrors();
        $textos = [];
        \Illuminate\Support\Facades\View::composer('pos.report', function ($view) use (&$textos) {
            $data = $view->getData();
            $textos[] = $data['type'] === 'sellers'
                ? $data['sellers'][0]['notes'][0]['lines'][0]['aroma']
                : $data['products'][0]['lines'][0]['aroma'];
        });

        $this->actingAs($this->super);
        foreach (['sellers', 'products'] as $type) {
            $this->get(route('admin.reports.pdf', ['type' => $type]))->assertOk();
        }

        $this->assertSame(array_fill(0, 2, "M1092 - {$this->eros->name}"), $textos);
    }

    public function test_los_gramos_extras_bajan_el_perfumol(): void
    {
        $this->bottle(200);
        $fijador = Aroma::where('gender', Aroma::FIXATIVE)->first();
        DB::transaction(fn () => app(FragranceStockService::class)->addBottle($this->matriz->id, $fijador->id, 'en_uso', 200, null, $this->super->id));
        $otra = Aroma::where('code', 'F1283')->first();
        DB::transaction(fn () => app(FragranceStockService::class)->addBottle($this->matriz->id, $otra->id, 'en_uso', 200, null, $this->super->id));
        $this->relleno->update(['fragrance_grams' => 12, 'perfumol_grams' => 18]);
        $gramos = Product::where('unit', 'g')->first();
        $gramos->update(['price' => 14]);
        $quedan = fn () => [$this->grams(), (float) FragranceBottle::where('aroma_id', $fijador->id)->sum('grams')];
        $vender = fn (int $extra, ?Aroma $aromaExtra = null) => $this->actingAs($this->vendedor)->post('/admin/pos', [
            'items' => [
                ['product_id' => $this->relleno->id, 'aroma_id' => $this->eros->id, 'quantity' => 1],
                ['product_id' => $gramos->id, 'aroma_id' => ($aromaExtra ?? $this->eros)->id, 'quantity' => $extra],
            ],
            'payments' => [['payment_method_id' => PaymentMethod::where('code', 'cash')->value('id'), 'amount' => 135 + 14 * $extra]],
        ])->assertSessionHasNoErrors();

        // 12 + 5 extras = 17 g de fragancia y 18 - 5 = 13 g de perfumol.
        $vender(5);
        $this->assertEquals([183, 187], $quedan());

        // Más extras que perfumol: no descuenta perfumol (nunca suma).
        $vender(20);
        $this->assertEquals([151, 187], $quedan());

        // Gramos de otra fragancia no le quitan perfumol a este envase.
        $vender(5, $otra);
        $this->assertEquals([139, 169], $quedan());
    }

    public function test_los_frascos_de_pizeta_pasan_a_en_uso(): void
    {
        $pizeta = $this->bottle(33, 'nuevos');
        $otro = $this->bottle(10, 'centro');
        DB::table('fragrance_bottles')->where('id', $pizeta->id)->update(['location' => 'pizeta_super']);
        DB::table('fragrance_location_orders')->insert(['location' => 'pizeta_super', 'position' => 2]);

        (require database_path('migrations/2026_12_29_120000_move_pizeta_bottles_to_en_uso.php'))->up();

        $this->assertSame(['en_uso', 33.0], [$pizeta->fresh()->location, $pizeta->fresh()->grams]);
        $this->assertSame('centro', $otro->fresh()->location);
        $this->assertDatabaseMissing('fragrance_location_orders', ['location' => 'pizeta_super']);
    }
}
