<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aroma;
use App\Models\Branch;
use App\Models\FragranceBottle;
use App\Models\FragranceMovement;
use App\Services\FragranceStockService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Alta y edición de fragancias: clave, nombre, tipo y sus frascos
 * (lugar y gramos) en la sucursal. La lista vive en Fragancias.
 */
class AromaController extends Controller
{
    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function store(Request $request, FragranceStockService $stock): RedirectResponse
    {
        $data = $this->validated($request);
        [$branchId, $bottles] = $this->bottlesInput($request);

        DB::transaction(function () use ($data, $branchId, $bottles, $stock, $request) {
            $aroma = Aroma::create($data);
            $this->syncBottles($aroma, $branchId, $bottles, $stock, $request->user()->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fragancia creada correctamente.']);

        return redirect()->route('admin.fragrance-stock.index', array_filter(['branch_id' => $branchId, 'search' => $data['code']]));
    }

    public function edit(Request $request, Aroma $aroma): Response
    {
        return $this->form($request, $aroma);
    }

    public function update(Request $request, Aroma $aroma, FragranceStockService $stock): RedirectResponse
    {
        $data = $this->validated($request, $aroma);
        [$branchId, $bottles] = $this->bottlesInput($request);

        DB::transaction(function () use ($aroma, $data, $branchId, $bottles, $stock, $request) {
            $aroma->update($data);
            $this->syncBottles($aroma, $branchId, $bottles, $stock, $request->user()->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fragancia actualizada correctamente.']);

        return redirect()->route('admin.fragrance-stock.index', array_filter(['branch_id' => $branchId, 'search' => $data['code']]));
    }

    public function destroy(Aroma $aroma): RedirectResponse
    {
        $hasHistory = $aroma->saleItems()->exists()
            || FragranceBottle::query()->where('aroma_id', $aroma->id)->exists()
            || FragranceMovement::query()->where('aroma_id', $aroma->id)->exists();

        if ($hasHistory) {
            $aroma->update(['is_active' => false]);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'La fragancia tiene ventas o frascos; se desactivó en lugar de eliminarse.']);
        } else {
            $aroma->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Fragancia eliminada.']);
        }

        return redirect()->route('admin.fragrance-stock.index');
    }

    private function form(Request $request, ?Aroma $aroma): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::operatingId($request, $request->integer('branch_id') ?: null);

        return Inertia::render('admin/aromas/Form', [
            'aroma' => $aroma,
            'genders' => Aroma::GENDERS,
            'locations' => FragranceBottle::LOCATIONS,
            'branch' => $branchId ? Branch::query()->find($branchId, ['id', 'name']) : null,
            'branches' => BranchAccess::all($user) ? BranchAccess::branches($user) : [],
            'bottles' => $aroma && $branchId
                ? FragranceBottle::query()->where('aroma_id', $aroma->id)->where('branch_id', $branchId)->orderBy('id')->get(['id', 'location', 'grams', 'notes'])
                : [],
            // Los frascos se capturan con el permiso de entradas y ajustes de inventario.
            'canBottles' => $user->can('inventory.entry') && $branchId,
        ]);
    }

    /**
     * Frascos enviados por el formulario: [sucursal, lista].
     * Sin permiso de inventario se ignoran (solo se guarda la clave y el nombre).
     *
     * @return array{0: int|null, 1: array<int, array<string, mixed>>}
     */
    private function bottlesInput(Request $request): array
    {
        if (! $request->user()->can('inventory.entry') || ! $request->has('bottles')) {
            return [null, []];
        }

        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'bottles' => ['array', 'max:100'],
            'bottles.*.id' => ['nullable', 'integer'],
            'bottles.*.location' => ['required', Rule::in(array_keys(FragranceBottle::LOCATIONS))],
            'bottles.*.grams' => ['required', 'numeric', 'min:0', 'max:100000'],
            'bottles.*.notes' => ['nullable', 'string', 'max:255'],
            'bottles.*.remove' => ['boolean'],
        ], [
            'bottles.*.grams.required' => 'Escribe los gramos del frasco (0 si aún no se pesa).',
        ]);

        $branchId = BranchAccess::operatingId($request, $data['branch_id'] ?? null);
        BranchAccess::ensure($request->user(), $branchId);

        return [$branchId, $data['bottles'] ?? []];
    }

    /** Crea, ajusta o da de baja los frascos de la fragancia en la sucursal. */
    private function syncBottles(Aroma $aroma, ?int $branchId, array $bottles, FragranceStockService $stock, int $userId): void
    {
        if (! $branchId) {
            return;
        }

        foreach ($bottles as $row) {
            $existing = ! empty($row['id'])
                ? FragranceBottle::query()->where('aroma_id', $aroma->id)->where('branch_id', $branchId)->find($row['id'])
                : null;

            if ($existing) {
                if (! empty($row['remove'])) {
                    $stock->removeBottle($existing, $userId);

                    continue;
                }

                $existing->update(['location' => $row['location'], 'notes' => $row['notes'] ?? null]);
                $stock->setGrams($existing, (float) $row['grams'], 'Gramos pesados en báscula', $userId);
            } elseif (empty($row['remove'])) {
                $stock->addBottle($branchId, $aroma->id, $row['location'], (float) $row['grams'], $row['notes'] ?? null, $userId);
            }
        }
    }

    private function validated(Request $request, ?Aroma $aroma = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^(MF|M|F)\d+$/i', Rule::unique('aromas', 'code')->ignore($aroma?->id)],
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::in(array_keys(Aroma::GENDERS))],
            'is_active' => ['boolean'],
        ], [
            'code.regex' => 'La clave debe ser M, F o MF seguida de números (ej. M1092).',
        ]);

        $data['code'] = strtoupper($data['code']);
        $data['name'] = mb_strtoupper($data['name']);

        return $data;
    }
}
