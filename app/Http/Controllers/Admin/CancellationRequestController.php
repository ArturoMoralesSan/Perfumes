<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SaleCancellationRequest;
use App\Services\SaleCancellationService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Solicitudes de cancelación de ventas y gastos (aprobación del SuperAdmin).
 */
class CancellationRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);
        $status = $request->input('status', 'all');
        $kind = $request->input('kind', 'all');

        $requests = SaleCancellationRequest::query()
            ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($kind === 'sales', fn ($q) => $q->whereNotNull('sale_id'))
            ->when($kind === 'expenses', fn ($q) => $q->whereNotNull('expense_id'))
            ->with([
                'sale:id,folio,total,sold_at,status,seller_id',
                'sale.seller:id,name',
                'expense:id,expense_type_id,user_id,person_name,amount,date',
                'expense.type:id,name',
                'expense.user:id,name',
                'branch:id,name',
                'requester:id,name',
                'reviewer:id,name',
            ])
            ->orderByRaw("status = 'pending' desc")
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/pos/cancellations/Index', [
            'requests' => $requests,
            'filters' => ['status' => $status, 'kind' => $kind, 'branch_id' => $branchId],
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'canApprove' => $user->can('cancellations.approve'),
        ]);
    }

    public function approve(Request $request, SaleCancellationRequest $cancellation, SaleCancellationService $service): RedirectResponse
    {
        $notes = $request->validate(['review_notes' => ['nullable', 'string', 'max:1000']])['review_notes'] ?? null;

        try {
            $service->approve($cancellation, $request->user()->id, $notes);
        } catch (RuntimeException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $cancellation->expense_id
            ? 'Cancelación aprobada. El gasto ya no se descuenta.'
            : 'Cancelación aprobada. El inventario fue regresado a la sucursal.']);

        return back();
    }

    public function reject(Request $request, SaleCancellationRequest $cancellation, SaleCancellationService $service): RedirectResponse
    {
        $notes = $request->validate(['review_notes' => ['nullable', 'string', 'max:1000']])['review_notes'] ?? null;

        try {
            $service->reject($cancellation, $request->user()->id, $notes);
        } catch (RuntimeException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud de cancelación rechazada.']);

        return back();
    }
}
