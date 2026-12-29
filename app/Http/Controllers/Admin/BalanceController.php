<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\BalanceService;
use App\Support\BranchAccess;
use App\Support\SalesFilters;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Balance por día: ventas, gastos y total. Sin permiso de reportes solo se ve el día de hoy.
 */
class BalanceController extends Controller
{
    public function __construct(private BalanceService $balance) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $this->filters($request);

        return Inertia::render('admin/pos/expenses/Balance', [
            ...$this->balance->summary($filters),
            'filters' => $filters,
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'canReports' => $user->can('reports.view'),
            'canCreate' => $user->can('expenses.create'),
        ]);
    }

    /** Ticket térmico: un día con su detalle, o un renglón por día si es un periodo. */
    public function ticket(Request $request): View
    {
        return view('pos.balance-ticket', $this->document($request));
    }

    public function pdf(Request $request): HttpResponse
    {
        $data = $this->document($request);

        return Pdf::loadView('pos.balance-pdf', $data)
            ->setPaper('letter')
            ->stream("balance_{$data['filters']['from']}_{$data['filters']['to']}.pdf");
    }

    private function document(Request $request): array
    {
        $filters = $this->filters($request);

        return [
            ...$this->balance->summary($filters),
            'filters' => $filters,
            'sellers' => $this->balance->sellers($filters),
            'expenses' => $this->balance->expenses($filters)->with(['type:id,name', 'branch:id,name'])->orderBy('date')->orderBy('id')->get(),
            'branch' => $filters['branch_id'] === null ? 'Todas las sucursales' : Branch::find($filters['branch_id'])?->name,
            'printedBy' => $request->user()->name,
            'appName' => config('app.name'),
        ];
    }

    /** Mismos filtros del Panel, sin vendedor: los gastos son de la sucursal. Sin fechas, el mes en curso. */
    private function filters(Request $request): array
    {
        $filters = [...SalesFilters::fromRequest($request), 'seller_id' => null];

        if ($request->user()->can('reports.view') && ! $request->filled('from') && ! $request->filled('to')) {
            $filters['from'] = today()->startOfMonth()->toDateString();
        }

        return $filters;
    }
}
