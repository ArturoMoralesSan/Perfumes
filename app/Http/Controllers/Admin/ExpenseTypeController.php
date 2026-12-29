<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpenseType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseTypeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/pos/expenses/Types', [
            'types' => ExpenseType::query()->withCount('expenses')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ExpenseType::create($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tipo de gasto agregado.']);

        return back();
    }

    public function update(Request $request, ExpenseType $expenseType): RedirectResponse
    {
        $expenseType->update($this->validated($request, $expenseType));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tipo de gasto actualizado.']);

        return back();
    }

    public function destroy(ExpenseType $expenseType): RedirectResponse
    {
        if ($expenseType->expenses()->exists()) {
            return back()->withErrors(['name' => "No se puede eliminar \"{$expenseType->name}\": ya tiene gastos registrados."]);
        }

        $expenseType->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tipo de gasto eliminado.']);

        return back();
    }

    private function validated(Request $request, ?ExpenseType $type = null): array
    {
        return $request->validate(
            ['name' => ['required', 'string', 'max:100', Rule::unique('expense_types', 'name')->ignore($type)]],
            ['name.unique' => 'Ya existe ese tipo de gasto.'],
            ['name' => 'nombre'],
        );
    }
}
