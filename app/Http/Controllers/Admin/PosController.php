<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aroma;
use App\Models\AromaPrice;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CashClosing;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\FragranceStockService;
use App\Services\InventoryService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Punto de venta físico (mostrador).
 */
class PosController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::operatingId($request, $request->integer('branch_id') ?: null);

        $branch = $branchId ? Branch::find($branchId) : null;

        $stocks = $branchId
            ? BranchStock::query()->where('branch_id', $branchId)->get()->keyBy('product_id')
            : collect();

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'category', 'unit', 'price', 'is_refillable', 'fragrance_grams', 'track_stock'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'category' => $p->category,
                'unit' => $p->unit,
                'is_refillable' => (bool) $p->is_refillable,
                // Gramos de fragancia por pieza (los productos en gramos usan la cantidad).
                'fragrance_grams' => (float) $p->fragrance_grams,
                'price' => (float) $p->price,
                'track_stock' => (bool) $p->track_stock,
                // Rellenos y gramos no llevan inventario: null = sin límite.
                'stock' => $p->track_stock ? (int) $stocks->get($p->id)?->stock : null,
            ]);

        $closedToday = $branchId && CashClosing::query()
            ->where('branch_id', $branchId)
            ->whereDate('closing_date', today())
            ->exists();

        return Inertia::render('admin/pos/Terminal', [
            'branch' => $branch?->only(['id', 'name', 'code']),
            'branches' => BranchAccess::all($user) ? BranchAccess::branches($user)->where('is_active', true)->values() : [],
            'products' => $products,
            'paymentMethods' => $this->paymentMethods(),
            'aromas' => $this->aromas($branchId),
            'sellers' => $branchId ? $this->sellers($branchId, $user) : [],
            'canChooseSeller' => $user->can('sales.assign-seller'),
            'canDiscount' => $user->can('sales.discount'),
            'canGift' => $user->can('sales.gift'),
            'closedToday' => $closedToday,
            'currentUserId' => $user->id,
        ]);
    }

    public function store(Request $request, InventoryService $inventory, FragranceStockService $fragrances): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'cash_received' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            // El fijador se descuenta solo; no se vende como fragancia.
            'items.*.aroma_id' => ['nullable', 'integer', Rule::exists('aromas', 'id')->whereNot('gender', Aroma::FIXATIVE)],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.is_gift' => ['nullable', 'boolean'],
            'items.*.gift_reason' => ['nullable', 'string', 'max:255'],
            // Sin pagos solo si el total queda en $0 (se revisa abajo).
            'payments' => ['nullable', 'array'],
            'payments.*.payment_method_id' => ['required', 'integer', 'distinct', 'exists:payment_methods,id'],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
        ], [
            'discount_percent.*' => 'El descuento debe ser un porcentaje entre 0 y 100.',
            'items.required' => 'Agrega al menos un producto.',
            'payments.*.payment_method_id.distinct' => 'Cada forma de pago solo puede usarse una vez por venta.',
        ]);

        $branchId = BranchAccess::operatingId($request, $validated['branch_id'] ?? null);

        if (! $branchId) {
            return back()->withErrors(['sale' => 'Tu usuario no tiene sucursal asignada. Pide al administrador que te asigne una.']);
        }

        BranchAccess::ensure($user, $branchId);

        $validated['payments'] ??= [];

        // Vendedor: el usuario en sesión, salvo que tenga permiso para asignar otro.
        $sellerId = $user->id;

        if (! empty($validated['seller_id']) && $user->can('sales.assign-seller')) {
            $seller = User::query()->where('is_active', true)->find($validated['seller_id']);

            if (! $seller || ($seller->branch_id !== $branchId && ! $seller->canAccessAllBranches())) {
                return back()->withErrors(['sale' => 'El vendedor seleccionado no pertenece a esta sucursal.']);
            }

            $sellerId = $seller->id;
        }

        $closed = CashClosing::query()->where('branch_id', $branchId)->whereDate('closing_date', today())->exists();

        if ($closed) {
            return back()->withErrors(['sale' => 'El día ya fue cerrado en esta sucursal. No se pueden registrar más ventas hoy.']);
        }

        try {
            $bottleNotices = [];
            $sale = DB::transaction(function () use ($validated, $branchId, $sellerId, $user, $inventory, $fragrances, &$bottleNotices) {
                $products = Product::query()
                    ->whereIn('id', collect($validated['items'])->pluck('product_id'))
                    ->where('is_active', true)
                    ->get()
                    ->keyBy('id');

                // Precios especiales por fragancia: [fragancia][producto] => precio.
                $special = AromaPrice::query()
                    ->whereIn('aroma_id', collect($validated['items'])->pluck('aroma_id')->filter())
                    ->get()
                    ->groupBy('aroma_id')
                    ->map(fn ($rows) => $rows->pluck('price', 'product_id'));

                $subtotal = 0.0;
                $lines = [];

                foreach ($validated['items'] as $item) {
                    $product = $products->get($item['product_id']);

                    if (! $product) {
                        throw new RuntimeException('Uno de los productos ya no está disponible.');
                    }

                    $isGift = (bool) ($item['is_gift'] ?? false);

                    if ($isGift && ! $user->can('sales.gift')) {
                        throw new RuntimeException('No tienes permiso para dar productos de obsequio.');
                    }

                    // Productos cerrados (cremas, atomizadores…) se venden tal cual: sin fragancia.
                    $aromaId = $product->is_refillable ? ($item['aroma_id'] ?? null) : null;
                    $basePrice = (float) ($special->get($aromaId)?->get($product->id) ?? $product->price);

                    if (! $isGift && $basePrice <= 0) {
                        throw new RuntimeException("El producto \"{$product->name}\" no tiene precio asignado.");
                    }

                    if ($product->is_refillable && $product->unit !== 'g' && (float) $product->fragrance_grams <= 0) {
                        throw new RuntimeException("Faltan los gramos de fragancia de \"{$product->name}\". Captúralos en Inventario › Productos / envases.");
                    }

                    if ($product->is_refillable && ! $aromaId) {
                        throw new RuntimeException("Selecciona la fragancia para \"{$product->name}\".");
                    }

                    // Obsequio: va en $0, pero descuenta inventario y fragancia como cualquier venta.
                    $price = $isGift ? 0.0 : $basePrice;
                    $qty = (int) $item['quantity'];
                    $lineTotal = round($price * $qty, 2);
                    $subtotal += $lineTotal;

                    $lines[] = [$product, $qty, $price, $lineTotal, $aromaId, $aromaId ? FragranceStockService::gramsFor($product, $qty) : 0.0, $isGift, $isGift ? ($item['gift_reason'] ?? null) : null];
                }

                // Descuento en %: se guarda el importe. En centavos enteros, igual que en la pantalla de venta.
                $percent = $user->can('sales.discount') ? (float) ($validated['discount_percent'] ?? 0) : 0.0;
                $discount = intdiv((int) round($subtotal * 100) * (int) round($percent * 100) + 5000, 10000) / 100;
                $total = round($subtotal - $discount, 2);

                if ($total > 0 && ! $validated['payments']) {
                    throw new RuntimeException('Agrega al menos una forma de pago.');
                }

                // Pagos
                $methods = PaymentMethod::query()
                    ->whereIn('id', collect($validated['payments'])->pluck('payment_method_id'))
                    ->where('is_active', true)
                    ->get()
                    ->keyBy('id');

                $paid = 0.0;
                $cashAmount = 0.0;

                foreach ($validated['payments'] as $payment) {
                    $method = $methods->get($payment['payment_method_id']);

                    if (! $method) {
                        throw new RuntimeException('Una de las formas de pago no está disponible.');
                    }

                    // Tarjeta: se cobra en la terminal bancaria y se captura la referencia del voucher.
                    if ($method->code === 'card' && blank($payment['reference'] ?? null)) {
                        throw new RuntimeException('Escribe la referencia del voucher de la terminal para el pago con tarjeta.');
                    }

                    $paid += (float) $payment['amount'];

                    if ($method->code === 'cash') {
                        $cashAmount += (float) $payment['amount'];
                    }
                }

                if (abs($paid - $total) > 0.009) {
                    throw new RuntimeException(
                        'La suma de los pagos ($'.number_format($paid, 2).') debe ser igual al total ($'.number_format($total, 2).').'
                    );
                }

                $cashReceived = null;
                $change = 0.0;

                if ($cashAmount > 0) {
                    $cashReceived = (float) ($validated['cash_received'] ?? $cashAmount);

                    if ($cashReceived + 0.009 < $cashAmount) {
                        throw new RuntimeException('El efectivo recibido es menor al importe en efectivo.');
                    }

                    $change = round($cashReceived - $cashAmount, 2);
                }

                $sale = Sale::create([
                    'folio' => 'TMP-'.Str::uuid(),
                    'branch_id' => $branchId,
                    'seller_id' => $sellerId,
                    'created_by' => $user->id,
                    'customer_name' => $validated['customer_name'] ?? null,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'total' => $total,
                    'cash_received' => $cashReceived,
                    'change_given' => $change,
                    'sales_channel' => 'branch',
                    'status' => 'completed',
                    'notes' => $validated['notes'] ?? null,
                    'sold_at' => now(),
                ]);

                $prefix = Branch::query()->whereKey($branchId)->value('code') ?: 'S'.$branchId;
                $sale->update(['folio' => strtoupper($prefix).'-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT)]);

                $gramsByAroma = [];
                $perfumolLines = []; // gramos de perfumol por fragancia (obsequios aparte)
                $extraGrams = [];    // gramos extras por fragancia (obsequios aparte)

                foreach ($lines as [$product, $qty, $price, $lineTotal, $aromaId, $grams, $isGift, $giftReason]) {
                    $sale->items()->create([
                        'product_id' => $product->id,
                        'aroma_id' => $aromaId,
                        'fragrance_grams' => $grams,
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'subtotal' => $lineTotal,
                        'is_gift' => $isGift,
                        'gift_reason' => $giftReason,
                    ]);

                    $key = $aromaId.($isGift ? '-obsequio' : '');

                    if ($product->unit === 'g') {
                        $extraGrams[$key] = ($extraGrams[$key] ?? 0) + $grams;
                    } else {
                        $perfumolLines[$key] = ($perfumolLines[$key] ?? 0) + FragranceStockService::perfumolFor($product, $qty);
                    }

                    $inventory->move($branchId, $product->id, -$qty, 'venta', $sale, "Venta {$sale->folio}", $user->id);

                    // Toda línea con fragancia exige que haya stock de esa fragancia (aunque el producto no tenga gramos capturados).
                    if ($aromaId) {
                        $gramsByAroma[$aromaId] = ($gramsByAroma[$aromaId] ?? 0) + $grams;
                    }
                }

                // Gramos de fragancia: se descuentan de los frascos (sumando todas las líneas de cada fragancia).
                foreach ($gramsByAroma as $aromaId => $grams) {
                    $bottleNotices[] = $fragrances->consume($branchId, $aromaId, $grams, $sale, "Venta {$sale->folio}", $user->id);
                }

                // Perfumol: sale de los frascos de tipo Fijador, según los gramos capturados en cada producto.
                // El envase no crece: cada gramo extra de la misma fragancia ocupa el lugar de un gramo de perfumol.
                $perfumol = 0.0;

                foreach ($perfumolLines as $key => $grams) {
                    $perfumol += max($grams - ($extraGrams[$key] ?? 0), 0);
                }

                if ($perfumol > 0) {
                    $fixatives = Aroma::query()->where('gender', Aroma::FIXATIVE)->where('is_active', true)->orderBy('id')->pluck('id')->all();

                    if (! $fixatives) {
                        throw new RuntimeException('No hay ningún fijador (perfumol) activo. Agrégalo en Fragancias con tipo Fijador.');
                    }

                    $bottleNotices[] = $fragrances->consume($branchId, $fixatives, $perfumol, $sale, "Venta {$sale->folio}", $user->id);
                }

                foreach ($validated['payments'] as $payment) {
                    $sale->payments()->create([
                        'payment_method_id' => $payment['payment_method_id'],
                        'amount' => $payment['amount'],
                        'reference' => filled($payment['reference'] ?? null) ? trim($payment['reference']) : null,
                    ]);
                }

                return $sale;
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['sale' => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => implode(' ', ["Venta {$sale->folio} registrada.", ...array_filter($bottleNotices)]),
        ]);

        return redirect()->route('admin.sales.show', ['sale' => $sale->id, 'nueva' => 1]);
    }

    /** Fragancias activas con los gramos que hay en la sucursal. */
    private function aromas(?int $branchId)
    {
        $grams = $branchId
            ? DB::table('fragrance_bottles')->where('branch_id', $branchId)
                ->groupBy('aroma_id')->selectRaw('aroma_id, SUM(grams) as grams')->pluck('grams', 'aroma_id')
            : collect();

        return Aroma::query()
            ->where('is_active', true)
            ->where('gender', '!=', Aroma::FIXATIVE)
            ->with('prices:id,aroma_id,product_id,price')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'gender'])
            ->map(fn (Aroma $a) => [
                ...$a->only(['id', 'code', 'name', 'gender']),
                'grams' => round((float) ($grams[$a->id] ?? 0), 2),
                // Precios especiales: { producto: precio }.
                'prices' => (object) $a->prices->pluck('price', 'product_id')->all(),
            ]);
    }

    private function paymentMethods()
    {
        return PaymentMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'code']);
    }

    private function sellers(int $branchId, User $user)
    {
        return User::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('branch_id', $branchId)->orWhere('id', $user->id))
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'customer'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
