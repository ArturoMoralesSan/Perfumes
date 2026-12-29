<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashClosing;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Services\SaleCancellationService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Gastos de la sucursal. Se registran con la fecha de hoy y, una vez hecho
 * el cierre del día, ya no se pueden agregar, cambiar ni eliminar.
 */
class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);
        $filters = [
            'branch_id' => $branchId,
            'expense_type_id' => $request->integer('expense_type_id') ?: null,
            'from' => $request->date('from')?->toDateString(),
            'to' => $request->date('to')?->toDateString(),
        ];

        $query = Expense::query()
            ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
            ->when($filters['expense_type_id'], fn ($q, $id) => $q->where('expense_type_id', $id))
            ->when($filters['from'], fn ($q, $d) => $q->where('date', '>=', $d))
            ->when($filters['to'], fn ($q, $d) => $q->where('date', '<=', $d));

        return Inertia::render('admin/pos/expenses/Index', [
            'total' => round((float) (clone $query)->active()->sum('amount'), 2),
            'count' => (clone $query)->active()->count(),
            'expenses' => $query
                ->with(['branch:id,name', 'type:id,name', 'user:id,name'])
                ->withExists(['cancellationRequests as has_pending_request' => fn ($q) => $q->where('status', 'pending')])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString(),
            'filters' => $filters,
            'types' => ExpenseType::query()->orderBy('name')->get(['id', 'name']),
            'branches' => BranchAccess::branches($user),
            'can' => [
                'create' => $user->can('expenses.create'),
                'edit' => $user->can('expenses.edit'),
                'delete' => $user->can('expenses.delete'),
                'requestCancel' => $user->can('expenses.cancel-request'),
                'approve' => $user->can('cancellations.approve'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->ensureOpen($data['branch_id'], today()->toDateString());

        Expense::create([...$data, 'user_id' => $request->user()->id, 'date' => today()->toDateString()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto registrado.']);

        return to_route('admin.expenses.index');
    }

    public function edit(Request $request, Expense $expense): Response
    {
        BranchAccess::ensure($request->user(), $expense->branch_id);
        abort_if($expense->cancelled_at !== null, 404);

        return $this->form($request, $expense);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        BranchAccess::ensure($request->user(), $expense->branch_id);
        $data = $this->validated($request);
        $this->ensureOpen($expense->branch_id, $expense->date->toDateString());
        $this->ensureOpen($data['branch_id'], $expense->date->toDateString());

        if ($expense->cancelled_at || $expense->cancellationRequests()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['expense' => 'El gasto está cancelado o tiene una cancelación pendiente; no se puede editar.']);
        }

        $expense->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto actualizado.']);

        return to_route('admin.expenses.index');
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        BranchAccess::ensure($request->user(), $expense->branch_id);
        $this->ensureOpen($expense->branch_id, $expense->date->toDateString());

        $expense->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto eliminado.']);

        return back();
    }

    /**
     * Solicita cancelar el gasto. Si quien la pide puede aprobar, se cancela de inmediato.
     */
    public function requestCancellation(Request $request, Expense $expense, SaleCancellationService $service): RedirectResponse
    {
        $user = $request->user();
        BranchAccess::ensure($user, $expense->branch_id);

        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], [
            'reason.required' => 'Indica el motivo de la cancelación.',
            'reason.min' => 'Describe el motivo con al menos 5 caracteres.',
        ]);

        try {
            $service->request($expense, $user, $validated['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $user->can('cancellations.approve') ? 'Gasto cancelado.' : 'Solicitud de cancelación enviada para aprobación.',
        ]);

        return back();
    }

    private function form(Request $request, ?Expense $expense = null): Response
    {
        return Inertia::render('admin/pos/expenses/Form', [
            'expense' => $expense?->only(['id', 'branch_id', 'expense_type_id', 'person_name', 'amount']),
            'date' => ($expense?->date ?? today())->toDateString(),
            'defaultBranchId' => BranchAccess::operatingId($request),
            'branches' => BranchAccess::branches($request->user())->where('is_active', true)->values(),
            'types' => ExpenseType::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'expense_type_id' => ['required', 'integer', 'exists:expense_types,id'],
            'amount' => ['required', 'numeric', 'between:0.01,999999.99'],
            'person_name' => ['required', 'string', 'max:255'],
        ], [], [
            'branch_id' => 'sucursal',
            'expense_type_id' => 'tipo de gasto',
            'amount' => 'monto',
            'person_name' => 'nombre',
        ]);

        $data['branch_id'] = (int) $data['branch_id'];
        BranchAccess::ensure($request->user(), $data['branch_id']);

        return $data;
    }

    /** El cierre ya contó los gastos de ese día. */
    private function ensureOpen(int $branchId, string $date): void
    {
        if (CashClosing::query()->where('branch_id', $branchId)->whereDate('closing_date', $date)->exists()) {
            throw ValidationException::withMessages([
                'expense' => 'Ese día ya fue cerrado en la sucursal. Para cambiar sus gastos hay que reabrir el día.',
            ]);
        }
    }
}
