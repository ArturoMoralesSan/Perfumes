<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aroma;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CashClosing;
use App\Models\PaymentMethod;
use App\Models\PointPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            ? BranchStock::query()->where('branch_id', $branchId)->pluck('stock', 'product_id')
            : collect();

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'category', 'unit', 'price', 'concentrated_price', 'is_refillable'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'category' => $p->category,
                'unit' => $p->unit,
                'is_refillable' => (bool) $p->is_refillable,
                'price' => (float) $p->price,
                'concentrated_price' => $p->is_refillable && (float) $p->concentrated_price > 0 ? (float) $p->concentrated_price : null,
                'stock' => (int) ($stocks[$p->id] ?? 0),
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
            'aromas' => Aroma::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'gender']),
            'sellers' => $branchId ? $this->sellers($branchId, $user) : [],
            'canChooseSeller' => $user->can('sales.assign-seller'),
            'canDiscount' => $user->can('sales.discount'),
            'closedToday' => $closedToday,
            'currentUserId' => $user->id,
            // Terminal Mercado Pago Point de la sucursal (solo si está activada)
            'pointTerminal' => (bool) $branch?->pointTerminalReady(),
        ]);
    }

    public function store(Request $request, InventoryService $inventory): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'cash_received' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.aroma_id' => ['nullable', 'integer', 'exists:aromas,id'],
            'items.*.concentrated' => ['nullable', 'boolean'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
            'payments.*.point_payment_id' => ['nullable', 'integer', 'distinct', 'exists:point_payments,id'],
        ], [
            'items.required' => 'Agrega al menos un producto.',
            'payments.required' => 'Agrega al menos una forma de pago.',
        ]);

        $branchId = BranchAccess::operatingId($request, $validated['branch_id'] ?? null);

        if (! $branchId) {
            return back()->withErrors(['sale' => 'Tu usuario no tiene sucursal asignada. Pide al administrador que te asigne una.']);
        }

        BranchAccess::ensure($user, $branchId);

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
            $sale = DB::transaction(function () use ($validated, $branchId, $sellerId, $user, $inventory) {
                $products = Product::query()
                    ->whereIn('id', collect($validated['items'])->pluck('product_id'))
                    ->where('is_active', true)
                    ->get()
                    ->keyBy('id');

                $subtotal = 0.0;
                $lines = [];

                foreach ($validated['items'] as $item) {
                    $product = $products->get($item['product_id']);

                    if (! $product) {
                        throw new RuntimeException('Uno de los productos ya no está disponible.');
                    }

                    if ((float) $product->price <= 0) {
                        throw new RuntimeException("El producto \"{$product->name}\" no tiene precio asignado.");
                    }

                    // Productos cerrados (cremas, atomizadores…) se venden tal cual: sin fragancia.
                    $aromaId = $product->is_refillable ? ($item['aroma_id'] ?? null) : null;

                    if ($product->is_refillable && ! $aromaId) {
                        throw new RuntimeException("Selecciona la fragancia para \"{$product->name}\".");
                    }

                    // Fragancia concentrada: otro precio, solo en envases rellenables que lo tengan.
                    $concentrated = $product->is_refillable && ! empty($item['concentrated']);

                    if ($concentrated && (float) $product->concentrated_price <= 0) {
                        throw new RuntimeException("\"{$product->name}\" no tiene precio de fragancia concentrada.");
                    }

                    $price = $concentrated ? (float) $product->concentrated_price : (float) $product->price;
                    $qty = (int) $item['quantity'];
                    $lineTotal = round($price * $qty, 2);
                    $subtotal += $lineTotal;

                    $lines[] = [$product, $qty, $price, $lineTotal, $aromaId, $concentrated];
                }

                $discount = $user->can('sales.discount') ? min((float) ($validated['discount'] ?? 0), $subtotal) : 0.0;
                $total = round($subtotal - $discount, 2);

                // Pagos
                $methods = PaymentMethod::query()
                    ->whereIn('id', collect($validated['payments'])->pluck('payment_method_id'))
                    ->where('is_active', true)
                    ->get()
                    ->keyBy('id');

                $paid = 0.0;
                $cashAmount = 0.0;
                $pointPayments = [];

                foreach ($validated['payments'] as $i => $payment) {
                    $method = $methods->get($payment['payment_method_id']);

                    if (! $method) {
                        throw new RuntimeException('Una de las formas de pago no está disponible.');
                    }

                    // Cobro hecho en la terminal Mercado Pago: debe estar aprobado, ser de esta
                    // sucursal, no estar usado en otra venta y coincidir con el importe.
                    if (! empty($payment['point_payment_id'])) {
                        $point = PointPayment::query()->lockForUpdate()->find($payment['point_payment_id']);

                        if (! $point || ! $point->isApproved() || $point->sale_id || $point->branch_id !== $branchId) {
                            throw new RuntimeException('El cobro de la terminal no está aprobado o ya se usó en otra venta.');
                        }

                        if ($method->code !== 'card' || abs((float) $point->amount - (float) $payment['amount']) > 0.009) {
                            throw new RuntimeException('El importe cobrado en la terminal ($'.number_format((float) $point->amount, 2).') no coincide con el pago con tarjeta.');
                        }

                        $pointPayments[$i] = $point;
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

                foreach ($lines as [$product, $qty, $price, $lineTotal, $aromaId, $concentrated]) {
                    $sale->items()->create([
                        'product_id' => $product->id,
                        'aroma_id' => $aromaId,
                        'is_concentrated' => $concentrated,
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'subtotal' => $lineTotal,
                    ]);

                    $inventory->move($branchId, $product->id, -$qty, 'venta', $sale, "Venta {$sale->folio}", $user->id);
                }

                foreach ($validated['payments'] as $i => $payment) {
                    $point = $pointPayments[$i] ?? null;

                    $sale->payments()->create([
                        'payment_method_id' => $payment['payment_method_id'],
                        'amount' => $payment['amount'],
                        'reference' => $point ? 'Mercado Pago '.($point->payment_id ?: $point->order_id) : ($payment['reference'] ?? null),
                    ]);

                    $point?->update(['sale_id' => $sale->id]);
                }

                return $sale;
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['sale' => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Venta {$sale->folio} registrada.",
        ]);

        return redirect()->route('admin.sales.show', ['sale' => $sale->id, 'nueva' => 1]);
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
