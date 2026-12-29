<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Existencias por sucursal, historial de movimientos y entradas / ajustes.
 */
class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);
        $search = $request->string('search')->trim()->toString();
        $onlyLow = $request->boolean('low');

        $branches = BranchAccess::branches($user);
        $visibleBranches = $branchId === null ? $branches : $branches->where('id', $branchId)->values();

        $stocks = BranchStock::query()
            ->whereIn('branch_id', $visibleBranches->pluck('id'))
            ->get(['branch_id', 'product_id', 'stock', 'showcase'])
            ->groupBy('product_id');

        $rows = Product::query()
            ->where('track_stock', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")))
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'category', 'unit', 'price', 'min_stock', 'is_active'])
            ->map(function (Product $p) use ($stocks, $visibleBranches) {
                $productStocks = $stocks[$p->id] ?? collect();
                $byBranch = $visibleBranches->mapWithKeys(fn ($b) => [
                    $b->id => (int) $productStocks->firstWhere('branch_id', $b->id)?->stock,
                ]);
                $showcase = (int) $productStocks->whereIn('branch_id', $visibleBranches->pluck('id'))->sum('showcase');

                $low = $byBranch->contains(fn ($s) => $s <= $p->min_stock);

                return [
                    'id' => $p->id,
                    'code' => $p->code,
                    'name' => $p->name,
                    'category' => $p->category,
                    'unit' => $p->unit,
                    'price' => (float) $p->price,
                    'min_stock' => $p->min_stock,
                    'is_active' => $p->is_active,
                    'stocks' => $byBranch,
                    'total' => $byBranch->sum(),
                    'showcase' => $showcase,
                    'drawer' => max($byBranch->sum() - $showcase, 0),
                    'low' => $low,
                    'value' => round($byBranch->sum() * (float) $p->price, 2),
                ];
            })
            ->when($onlyLow, fn ($c) => $c->where('low', true))
            ->values();

        return Inertia::render('admin/pos/inventory/Index', [
            'rows' => $rows,
            'branches' => $visibleBranches->values(),
            'allBranches' => $branches,
            'canAllBranches' => BranchAccess::all($user),
            'filters' => ['search' => $search, 'branch_id' => $branchId, 'low' => $onlyLow],
            'summary' => [
                'units' => $rows->sum('total'),
                'value' => round($rows->sum('value'), 2),
                'low' => $rows->where('low', true)->where('is_active', true)->count(),
            ],
            'canEntry' => $user->can('inventory.entry'),
        ]);
    }

    public function movements(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);

        $filters = [
            'branch_id' => $branchId,
            'product_id' => $request->integer('product_id') ?: null,
            'type' => $request->string('type')->toString(),
            'user_id' => $request->integer('user_id') ?: null,
            'from' => $request->input('from'),
            'to' => $request->input('to'),
        ];

        $movements = InventoryMovement::query()
            ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
            ->when($filters['product_id'], fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['type'] !== '', fn ($q) => $q->where('type', $filters['type']))
            ->when($filters['user_id'], fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['from'], fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'], fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->with(['branch:id,name', 'product:id,code,name,unit', 'user:id,name', 'reference'])
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $movements->getCollection()->transform(function (InventoryMovement $m) {
            $m->reference_label = match (true) {
                $m->reference instanceof Sale => $m->reference->folio,
                $m->reference instanceof StockTransfer => $m->reference->folio,
                default => null,
            };
            $m->reference_kind = $m->reference ? class_basename($m->reference) : null;
            $m->unsetRelation('reference');

            return $m;
        });

        return Inertia::render('admin/pos/inventory/Movements', [
            'movements' => $movements,
            'filters' => $filters,
            'types' => InventoryMovement::TYPES,
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'products' => Product::query()->orderBy('name')->get(['id', 'code', 'name']),
            'users' => User::query()
                ->whereIn('id', InventoryMovement::query()->select('user_id')->distinct())
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::operatingId($request, $request->integer('branch_id') ?: null);

        $stocks = BranchStock::query()->where('branch_id', $branchId)->get()->keyBy('product_id');

        return Inertia::render('admin/pos/inventory/Entry', [
            'branch' => Branch::find($branchId)?->only(['id', 'name']),
            'branches' => BranchAccess::branches($user)->where('is_active', true)->values(),
            'canAllBranches' => BranchAccess::all($user),
            'type' => $request->input('type', 'entrada'),
            'products' => Product::query()
                ->where('is_active', true)
                ->where('track_stock', true)
                ->orderBy('category')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'category', 'unit'])
                ->map(fn ($p) => [
                    ...$p->toArray(),
                    'stock' => (int) $stocks->get($p->id)?->stock,
                    'showcase' => (int) $stocks->get($p->id)?->showcase,
                    'drawer' => (int) $stocks->get($p->id)?->drawer,
                ]),
        ]);
    }

    public function store(Request $request, InventoryService $inventory): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'type' => ['required', Rule::in(['entrada', 'ajuste', 'merma', 'a_vitrina', 'a_cajon'])],
            'location' => ['nullable', Rule::in(array_keys(InventoryMovement::LOCATIONS))],
            'notes' => [Rule::requiredIf(fn () => in_array($request->input('type'), ['ajuste', 'merma'], true)), 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('track_stock', true)],
            'items.*.quantity' => [Rule::requiredIf(fn () => $request->input('type') !== 'ajuste'), 'nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.remove' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.showcase' => [Rule::requiredIf(fn () => $request->input('type') === 'ajuste'), 'nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.drawer' => [Rule::requiredIf(fn () => $request->input('type') === 'ajuste'), 'nullable', 'integer', 'min:0', 'max:1000000'],
        ], [
            'notes.required' => 'Indica el motivo del ajuste o la merma.',
            'items.required' => 'Captura la cantidad de al menos un producto.',
        ]);

        $branchId = BranchAccess::operatingId($request, $validated['branch_id'] ?? null);
        BranchAccess::ensure($user, $branchId);

        $items = collect($validated['items'])->filter(fn ($i) => $validated['type'] === 'ajuste' || ($i['quantity'] ?? 0) > 0
            || ($validated['type'] === 'entrada' && ($i['remove'] ?? 0) > 0));

        if ($items->isEmpty()) {
            return back()->withErrors(['items' => 'Captura la cantidad de al menos un producto.']);
        }

        try {
            $count = DB::transaction(function () use ($items, $validated, $branchId, $inventory) {
                $count = 0;

                foreach ($items as $item) {
                    $qty = (int) ($item['quantity'] ?? 0);
                    $notes = $validated['notes'] ?? null;

                    $movement = match ($validated['type']) {
                        'entrada' => $qty === 0 ? null : $inventory->move($branchId, $item['product_id'], $qty, 'entrada', null, $notes, location: $validated['location'] ?? 'cajon'),
                        'merma' => $inventory->move($branchId, $item['product_id'], -$qty, 'merma', null, $notes),
                        'ajuste' => $inventory->setTo($branchId, $item['product_id'], (int) $item['showcase'], (int) $item['drawer'], $notes),
                        'a_vitrina' => $inventory->relocate($branchId, $item['product_id'], $qty, 'vitrina', $notes),
                        'a_cajon' => $inventory->relocate($branchId, $item['product_id'], $qty, 'cajon', $notes),
                    };

                    $count += $movement ? 1 : 0;

                    // En la misma captura se pueden quitar piezas (corrección).
                    if ($validated['type'] === 'entrada' && ($item['remove'] ?? 0) > 0) {
                        $removed = $inventory->remove($branchId, $item['product_id'], (int) $item['remove'], $validated['location'] ?? 'cajon', $notes ?: 'Corrección: se quitaron piezas capturadas de más');
                        $count += $removed ? 1 : 0;
                    }
                }

                return $count;
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['items' => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $count ? "Se registraron {$count} movimientos de inventario." : 'No hubo diferencias que ajustar.',
        ]);

        return redirect()->route('admin.inventory.index', ['branch_id' => BranchAccess::all($user) ? $branchId : null]);
    }
}
