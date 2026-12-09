<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\User;
use App\Services\SaleCancellationService;
use App\Support\BranchAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Ventas físicas: listado, detalle, ticket y solicitud de cancelación.
 */
class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);

        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'branch_id' => $branchId,
            'seller_id' => $request->integer('seller_id') ?: null,
            'status' => $request->string('status')->toString(),
            'payment_method_id' => $request->integer('payment_method_id') ?: null,
            'from' => $request->input('from', today()->toDateString()),
            'to' => $request->input('to', today()->toDateString()),
        ];

        $query = Sale::query()
            ->whereNotNull('branch_id')
            ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
            ->when($filters['search'] !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('folio', 'like', "%{$filters['search']}%")
                ->orWhere('customer_name', 'like', "%{$filters['search']}%")))
            ->when($filters['seller_id'], fn ($q, $id) => $q->where('seller_id', $id))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['payment_method_id'], fn ($q, $id) => $q->whereHas('payments', fn ($p) => $p->where('payment_method_id', $id)))
            ->when($filters['from'], fn ($q, $d) => $q->whereDate('sold_at', '>=', $d))
            ->when($filters['to'], fn ($q, $d) => $q->whereDate('sold_at', '<=', $d));

        $totals = [
            'count' => (clone $query)->where('status', '!=', 'cancelled')->count(),
            'total' => round((float) (clone $query)->where('status', '!=', 'cancelled')->sum('total'), 2),
            'cancelled' => (clone $query)->where('status', 'cancelled')->count(),
        ];

        $sales = $query
            ->with(['branch:id,name', 'seller:id,name', 'payments.paymentMethod:id,name,code'])
            ->withSum('items as items_count', 'quantity')
            ->withExists(['cancellationRequests as has_pending_request' => fn ($q) => $q->where('status', 'pending')])
            ->latest('sold_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/pos/sales/Index', [
            'sales' => $sales,
            'totals' => $totals,
            'filters' => $filters,
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'sellers' => $this->sellerOptions($branchId),
            'paymentMethods' => PaymentMethod::query()->orderBy('sort_order')->get(['id', 'name']),
            'statuses' => Sale::STATUS_LABELS,
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        BranchAccess::ensure($request->user(), $sale->branch_id);

        $sale->load([
            'branch:id,name,code,phone',
            'seller:id,name',
            'creator:id,name',
            'canceller:id,name',
            'items.product:id,code,name,unit',
            'items.aroma:id,code,name',
            'payments.paymentMethod:id,name,code',
            'cashClosing:id,closing_date',
            'cancellationRequests' => fn ($q) => $q->latest()->with(['requester:id,name', 'reviewer:id,name']),
        ]);

        $user = $request->user();
        $hasPending = $sale->cancellationRequests->contains('status', 'pending');

        return Inertia::render('admin/pos/sales/Show', [
            'sale' => $sale,
            'statusLabel' => Sale::STATUS_LABELS[$sale->status] ?? $sale->status,
            'justCreated' => $request->boolean('nueva'),
            'can' => [
                'requestCancel' => $sale->status !== 'cancelled' && ! $hasPending && $user->can('sales.cancel-request'),
                'approve' => $user->can('cancellations.approve'),
            ],
            'pendingRequestId' => $sale->cancellationRequests->firstWhere('status', 'pending')?->id,
        ]);
    }

    /**
     * Ticket imprimible (80 mm).
     */
    public function ticket(Request $request, Sale $sale): View
    {
        BranchAccess::ensure($request->user(), $sale->branch_id);

        $sale->load(['branch', 'seller:id,name', 'items.product:id,name,unit', 'items.aroma:id,code,name', 'payments.paymentMethod:id,name']);

        return view('pos.ticket', ['sale' => $sale, 'appName' => config('app.name')]);
    }

    /**
     * PDF tamaño carta de la venta (además del ticket térmico).
     */
    public function pdf(Request $request, Sale $sale): HttpResponse
    {
        BranchAccess::ensure($request->user(), $sale->branch_id);

        $sale->load(['branch', 'seller:id,name', 'items.product:id,code,name,unit', 'items.aroma:id,code,name', 'payments.paymentMethod:id,name']);

        return Pdf::loadView('pos.sale-pdf', ['sale' => $sale, 'appName' => config('app.name')])
            ->setPaper('letter')
            ->stream("venta_{$sale->folio}.pdf");
    }

    /**
     * Genera solicitud de cancelación. Si quien la pide puede aprobar, se aplica de inmediato.
     */
    public function requestCancellation(Request $request, Sale $sale, SaleCancellationService $service): RedirectResponse
    {
        $user = $request->user();
        BranchAccess::ensure($user, $sale->branch_id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'reason.required' => 'Indica el motivo de la cancelación.',
            'reason.min' => 'Describe el motivo con al menos 5 caracteres.',
        ]);

        if ($sale->status === 'cancelled') {
            return back()->withErrors(['reason' => 'La venta ya está cancelada.']);
        }

        if ($sale->cancellationRequests()->where('status', 'pending')->exists()) {
            return back()->withErrors(['reason' => 'Ya existe una solicitud pendiente para esta venta.']);
        }

        try {
            DB::transaction(function () use ($sale, $user, $validated, $service) {
                $cancellation = SaleCancellationRequest::create([
                    'sale_id' => $sale->id,
                    'branch_id' => $sale->branch_id,
                    'requested_by' => $user->id,
                    'reason' => $validated['reason'],
                    'status' => 'pending',
                ]);

                if ($user->can('cancellations.approve')) {
                    $service->approve($cancellation, $user->id, 'Aprobada directamente por quien la solicitó.');
                } else {
                    DB::afterCommit(fn () => $service->notifyRequested($cancellation));
                }
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $user->can('cancellations.approve')
                ? "Venta {$sale->folio} cancelada. El inventario fue regresado."
                : 'Solicitud de cancelación enviada para aprobación.',
        ]);

        return redirect()->route('admin.sales.show', $sale);
    }

    private function sellerOptions(?int $branchId)
    {
        return User::query()
            ->whereIn('id', Sale::query()
                ->whereNotNull('seller_id')
                ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
                ->select('seller_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
