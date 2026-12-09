<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Services\InventoryService;
use App\Services\TransferNotifier;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Traspasos de mercancía entre sucursales. Se solicitan y el SuperAdmin aprueba;
 * al aprobar se descuenta del origen y se suma al destino.
 */
class StockTransferController extends Controller
{
    public const STATUS = [
        'pending' => 'Pendiente',
        'approved' => 'Aprobado',
        'rejected' => 'Rechazado',
        'cancelled' => 'Cancelado',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);
        $status = $request->input('status', 'all');

        $transfers = StockTransfer::query()
            ->when($branchId !== null, fn ($q) => $q->where(fn ($q) => $q
                ->where('from_branch_id', $branchId)
                ->orWhere('to_branch_id', $branchId)))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with(['fromBranch:id,name', 'toBranch:id,name', 'requester:id,name', 'reviewer:id,name'])
            ->withSum('items as units', 'quantity')
            ->withCount('items')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/pos/transfers/Index', [
            'transfers' => $transfers,
            'filters' => ['status' => $status, 'branch_id' => $branchId],
            'statuses' => self::STATUS,
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'canCreate' => $user->can('transfers.create') && Branch::transfersEnabled(),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if (! Branch::transfersEnabled()) {
            return $this->transfersDisabled();
        }

        $user = $request->user();
        $fromId = BranchAccess::operatingId($request, $request->integer('from_branch_id') ?: null);

        $stocks = BranchStock::query()->where('branch_id', $fromId)->pluck('stock', 'product_id');

        return Inertia::render('admin/pos/transfers/Create', [
            'fromBranch' => Branch::find($fromId)?->only(['id', 'name']),
            'fromBranches' => BranchAccess::branches($user)->where('is_active', true)->values(),
            'toBranches' => Branch::query()->where('is_active', true)->where('id', '!=', $fromId)->orderBy('name')->get(['id', 'name']),
            'canAllBranches' => BranchAccess::all($user),
            'products' => Product::query()
                ->where('is_active', true)
                ->where('track_stock', true)
                ->orderBy('category')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'category', 'unit'])
                ->map(fn ($p) => [...$p->toArray(), 'stock' => (int) ($stocks[$p->id] ?? 0)]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! Branch::transfersEnabled()) {
            return $this->transfersDisabled();
        }

        $user = $request->user();

        $validated = $request->validate([
            'from_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'to_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('track_stock', true)],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ], [
            'to_branch_id.required' => 'Selecciona la sucursal destino.',
            'items.required' => 'Agrega al menos un producto.',
        ]);

        $fromId = BranchAccess::operatingId($request, $validated['from_branch_id'] ?? null);
        BranchAccess::ensure($user, $fromId);

        if ($fromId === (int) $validated['to_branch_id']) {
            return back()->withErrors(['to_branch_id' => 'La sucursal destino debe ser distinta a la de origen.']);
        }

        $transfer = DB::transaction(function () use ($validated, $fromId, $user) {
            $transfer = StockTransfer::create([
                'folio' => 'TMP-'.uniqid(),
                'from_branch_id' => $fromId,
                'to_branch_id' => $validated['to_branch_id'],
                'requested_by' => $user->id,
                'notes' => $validated['notes'] ?? null,
                'status' => 'pending',
            ]);

            $transfer->update(['folio' => 'T-'.str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($validated['items'] as $item) {
                $transfer->items()->create($item);
            }

            return $transfer;
        });

        app(TransferNotifier::class)->requested($transfer);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Traspaso {$transfer->folio} solicitado. Queda pendiente de aprobación."]);

        return redirect()->route('admin.transfers.show', $transfer);
    }

    private function transfersDisabled(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => 'Los traspasos requieren al menos dos sucursales activas.']);

        return redirect()->route('admin.transfers.index');
    }

    public function show(Request $request, StockTransfer $transfer): Response
    {
        $user = $request->user();
        $this->ensureVisible($request, $transfer);

        $transfer->load(['fromBranch:id,name', 'toBranch:id,name', 'requester:id,name', 'reviewer:id,name', 'items.product:id,code,name,unit']);

        $fromStocks = BranchStock::query()->where('branch_id', $transfer->from_branch_id)->pluck('stock', 'product_id');

        return Inertia::render('admin/pos/transfers/Show', [
            'transfer' => $transfer,
            'statusLabel' => self::STATUS[$transfer->status] ?? $transfer->status,
            'fromStocks' => $fromStocks,
            'can' => [
                'approve' => $transfer->status === 'pending' && $user->can('transfers.approve'),
                'cancel' => $transfer->status === 'pending' && ($transfer->requested_by === $user->id || $user->can('transfers.approve')),
            ],
        ]);
    }

    public function approve(Request $request, StockTransfer $transfer, InventoryService $inventory): RedirectResponse
    {
        $notes = $request->validate(['review_notes' => ['nullable', 'string', 'max:1000']])['review_notes'] ?? null;

        try {
            DB::transaction(function () use ($transfer, $inventory, $request, $notes) {
                $transfer = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

                if ($transfer->status !== 'pending') {
                    throw new RuntimeException('El traspaso ya fue atendido.');
                }

                $transfer->load('items');
                $userId = $request->user()->id;

                foreach ($transfer->items as $item) {
                    $inventory->move($transfer->from_branch_id, $item->product_id, -$item->quantity, 'traspaso_salida', $transfer, "Traspaso {$transfer->folio}", $userId);
                    $inventory->move($transfer->to_branch_id, $item->product_id, $item->quantity, 'traspaso_entrada', $transfer, "Traspaso {$transfer->folio}", $userId);
                }

                $transfer->update([
                    'status' => 'approved',
                    'reviewed_by' => $userId,
                    'reviewed_at' => now(),
                    'review_notes' => $notes,
                ]);

                DB::afterCommit(fn () => app(TransferNotifier::class)->reviewed($transfer));
            });
        } catch (RuntimeException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Traspaso {$transfer->folio} aprobado. Inventario actualizado en ambas sucursales."]);

        return back();
    }

    public function reject(Request $request, StockTransfer $transfer): RedirectResponse
    {
        return $this->close($request, $transfer, 'rejected', 'Traspaso rechazado.');
    }

    public function cancel(Request $request, StockTransfer $transfer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($transfer->requested_by === $user->id || $user->can('transfers.approve'), 403);

        return $this->close($request, $transfer, 'cancelled', 'Traspaso cancelado.');
    }

    private function close(Request $request, StockTransfer $transfer, string $status, string $message): RedirectResponse
    {
        $notes = $request->validate(['review_notes' => ['nullable', 'string', 'max:1000']])['review_notes'] ?? null;

        if ($transfer->status !== 'pending') {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'El traspaso ya fue atendido.']);

            return back();
        }

        $transfer->update([
            'status' => $status,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ]);

        app(TransferNotifier::class)->reviewed($transfer);

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function ensureVisible(Request $request, StockTransfer $transfer): void
    {
        $user = $request->user();

        if (BranchAccess::all($user)) {
            return;
        }

        abort_unless(in_array($user->branch_id, [$transfer->from_branch_id, $transfer->to_branch_id], true), 403);
    }
}
