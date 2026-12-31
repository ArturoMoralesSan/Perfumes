<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CashClosing;
use App\Models\Sale;
use App\Models\SaleCancellationRequest;
use App\Models\SaleItem;
use App\Services\CashClosingService;
use App\Support\BranchAccess;
use App\Support\SellerNotes;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Cierres diarios por sucursal: efectivo, tarjeta, transferencia y por vendedor.
 */
class CashClosingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);

        $closings = CashClosing::query()
            ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
            ->when($request->input('from'), fn ($q, $d) => $q->whereDate('closing_date', '>=', $d))
            ->when($request->input('to'), fn ($q, $d) => $q->whereDate('closing_date', '<=', $d))
            ->with(['branch:id,name', 'closedBy:id,name'])
            ->orderByDesc('closing_date')
            ->orderBy('branch_id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/pos/closings/Index', [
            'closings' => $closings,
            'filters' => ['branch_id' => $branchId, 'from' => $request->input('from'), 'to' => $request->input('to')],
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'canCreate' => $user->can('closings.create'),
        ]);
    }

    public function create(Request $request, CashClosingService $service): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::operatingId($request, $request->integer('branch_id') ?: null);
        BranchAccess::ensure($user, $branchId);

        $date = $this->date($request);

        $existing = CashClosing::query()->where('branch_id', $branchId)->whereDate('closing_date', $date)->first();

        return Inertia::render('admin/pos/closings/Create', [
            'branch' => Branch::find($branchId)?->only(['id', 'name']),
            'branches' => BranchAccess::branches($user)->where('is_active', true)->values(),
            'canAllBranches' => BranchAccess::all($user),
            'date' => $date->toDateString(),
            'summary' => $branchId ? $service->summary($branchId, $date) : null,
            'existingId' => $existing?->id,
            'canExpense' => $user->can('expenses.create'),
            'pendingCancellations' => SaleCancellationRequest::query()
                ->where('branch_id', $branchId)
                ->where('status', 'pending')
                ->where(fn ($q) => $q
                    ->whereHas('sale', fn ($q) => $q->whereDate('sold_at', $date))
                    ->orWhereHas('expense', fn ($q) => $q->whereDate('date', $date)))
                ->count(),
        ]);
    }

    public function store(Request $request, CashClosingService $service): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'cash_counted' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'cash_counted.required' => 'Captura el efectivo contado en caja.',
        ]);

        $branchId = BranchAccess::operatingId($request, $validated['branch_id'] ?? null);
        BranchAccess::ensure($user, $branchId);

        $date = CarbonImmutable::parse($validated['date']);

        if (CashClosing::query()->where('branch_id', $branchId)->whereDate('closing_date', $date)->exists()) {
            return back()->withErrors(['date' => 'Ya existe un cierre para esta sucursal en esa fecha.']);
        }

        $closing = DB::transaction(function () use ($service, $branchId, $date, $validated, $user) {
            $s = $service->summary($branchId, $date);

            $expected = round((float) $validated['opening_cash'] + $s['cash_total'] - $s['expenses_total'], 2);

            $closing = CashClosing::create([
                'branch_id' => $branchId,
                'closing_date' => $date->toDateString(),
                'closed_by' => $user->id,
                'sales_count' => $s['sales_count'],
                'cancelled_count' => $s['cancelled_count'],
                'items_count' => $s['items_count'],
                'total_sales' => $s['total_sales'],
                'total_discount' => $s['total_discount'],
                'cash_total' => $s['cash_total'],
                'card_total' => $s['card_total'],
                'transfer_total' => $s['transfer_total'],
                'other_total' => $s['other_total'],
                'expenses_total' => $s['expenses_total'],
                'payment_totals' => $s['payment_totals'],
                'seller_totals' => $s['seller_totals'],
                'opening_cash' => $validated['opening_cash'],
                'cash_expected' => $expected,
                'cash_counted' => $validated['cash_counted'],
                'difference' => round((float) $validated['cash_counted'] - $expected, 2),
                'notes' => $validated['notes'] ?? null,
            ]);

            Sale::query()
                ->where('branch_id', $branchId)
                ->whereBetween('sold_at', [$date->startOfDay(), $date->endOfDay()])
                ->update(['cash_closing_id' => $closing->id]);

            return $closing;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cierre del día registrado.']);

        return redirect()->route('admin.closings.show', $closing);
    }

    public function show(Request $request, CashClosing $closing, CashClosingService $service): Response
    {
        $user = $request->user();
        BranchAccess::ensure($user, $closing->branch_id);

        $data = $this->detail($closing, $service);

        return Inertia::render('admin/pos/closings/Show', [
            ...$data,
            'canReopen' => $user->can('closings.reopen'),
            // Sin permiso de reportes el balance solo muestra el día de hoy.
            'canTicket' => $user->can('expenses.view') && ($user->can('reports.view') || $closing->closing_date->isToday()),
        ]);
    }

    /**
     * PDF del cierre del día (cuadre, notas por vendedor, gastos y productos).
     */
    public function pdf(Request $request, CashClosing $closing, CashClosingService $service): HttpResponse
    {
        BranchAccess::ensure($request->user(), $closing->branch_id);

        $data = $this->detail($closing, $service);
        [$cancelled, $valid] = $data['sales']->partition(fn (Sale $s) => $s->status === 'cancelled');

        $items = SaleItem::query()
            ->whereIn('sale_id', $valid->pluck('id'))
            ->with(SellerNotes::RELATIONS)
            ->orderBy('sale_id')
            ->orderBy('id')
            ->get();

        return Pdf::loadView('pos.closing-pdf', [
            ...$data,
            'sellers' => SellerNotes::group($items),
            'cancelled' => $cancelled,
            'appName' => config('app.name'),
        ])
            ->setPaper('letter')
            ->stream("cierre_{$closing->branch?->name}_{$closing->closing_date->format('Y-m-d')}.pdf");
    }

    private function detail(CashClosing $closing, CashClosingService $service): array
    {
        $closing->load(['branch:id,name', 'closedBy:id,name']);

        $current = $service->summary($closing->branch_id, CarbonImmutable::parse($closing->closing_date));

        $sales = Sale::query()
            ->where('branch_id', $closing->branch_id)
            ->whereDate('sold_at', $closing->closing_date)
            ->with(['seller:id,name', 'payments.paymentMethod:id,name'])
            ->withSum('items as items_count', 'quantity')
            ->orderBy('sold_at')
            ->get(['id', 'folio', 'seller_id', 'total', 'status', 'sold_at']);

        return [
            'closing' => $closing,
            'products' => $current['products'],
            'gifts' => $current['gifts'],
            'expenses' => $current['expenses'],
            'sales' => $sales,
            // Si después del cierre se aprobó alguna cancelación, el total actual difiere.
            'currentTotal' => $current['total_sales'],
            'currentExpenses' => $current['expenses_total'],
        ];
    }

    /**
     * Reabrir el día (elimina el cierre). Solo SuperAdmin.
     */
    public function destroy(CashClosing $closing): RedirectResponse
    {
        DB::transaction(function () use ($closing) {
            Sale::query()->where('cash_closing_id', $closing->id)->update(['cash_closing_id' => null]);
            $closing->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cierre eliminado. El día quedó abierto nuevamente.']);

        return redirect()->route('admin.closings.index');
    }

    private function date(Request $request): CarbonImmutable
    {
        try {
            $date = $request->filled('date') ? CarbonImmutable::parse($request->input('date')) : CarbonImmutable::today();
        } catch (\Throwable) {
            $date = CarbonImmutable::today();
        }

        return $date->isFuture() ? CarbonImmutable::today() : $date;
    }
}
