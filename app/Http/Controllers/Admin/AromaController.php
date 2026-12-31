<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aroma;
use App\Models\AromaPrice;
use App\Models\Branch;
use App\Models\FragranceBottle;
use App\Models\FragranceMovement;
use App\Models\Product;
use App\Services\FragranceStockService;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        $prices = $this->pricesInput($request);

        $notice = null;
        DB::transaction(function () use ($data, $branchId, $bottles, $prices, $stock, $request, &$notice) {
            $aroma = Aroma::create($data);
            $this->syncPrices($aroma, $prices);
            $notice = $this->syncBottles($aroma, $branchId, $bottles, $stock, $request->user()->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => trim("Fragancia creada correctamente. {$notice}")]);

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
        $prices = $this->pricesInput($request);

        $notice = null;
        DB::transaction(function () use ($aroma, $data, $branchId, $bottles, $prices, $stock, $request, &$notice) {
            $aroma->update($data);
            $this->syncPrices($aroma, $prices);
            $notice = $this->syncBottles($aroma, $branchId, $bottles, $stock, $request->user()->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => trim("Fragancia actualizada correctamente. {$notice}")]);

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
        $canPrices = $user->can('products.edit');

        return Inertia::render('admin/aromas/Form', [
            'aroma' => $aroma,
            'genders' => Aroma::GENDERS,
            'locations' => FragranceBottle::LOCATIONS,
            'branch' => $branchId ? Branch::query()->find($branchId, ['id', 'name']) : null,
            'branches' => BranchAccess::all($user) ? BranchAccess::branches($user) : [],
            'bottles' => $aroma && $branchId
                ? FragranceBottle::query()->where('aroma_id', $aroma->id)->where('branch_id', $branchId)->orderByRaw("location = 'terminado'")->orderBy('id')->get(['id', 'location', 'grams', 'notes'])
                : [],
            // Los frascos se capturan con el permiso de entradas y ajustes de inventario.
            'canBottles' => $user->can('inventory.entry') && $branchId,
            // Los precios especiales los captura quien puede cambiar precios de productos.
            'canPrices' => $canPrices,
            'prices' => $canPrices && $aroma ? $aroma->prices()->whereIn('product_id', $this->pricedProducts()->select('id'))->orderBy('id')->get(['product_id', 'price']) : [],
            'products' => $canPrices ? $this->pricedProducts()->orderBy('category')->orderBy('name')->get(['id', 'name', 'unit', 'price']) : [],
            'copyFrom' => $canPrices
                ? Aroma::query()->whereHas('prices')->when($aroma, fn ($q) => $q->whereKeyNot($aroma->id))
                    ->with('prices:id,aroma_id,product_id,price')->orderBy('name')->get(['id', 'code', 'name'])
                : [],
        ]);
    }

    /** Productos que llevan fragancia: los únicos que pueden tener precio especial. */
    private function pricedProducts()
    {
        return Product::query()->where('is_refillable', true);
    }

    /** Precios especiales del formulario; null = no se tocan (sin permiso, no enviados o fijador). */
    private function pricesInput(Request $request): ?array
    {
        if (! $request->user()->can('products.edit') || ! $request->has('prices') || $request->input('gender') === Aroma::FIXATIVE) {
            return null;
        }

        return $request->validate([
            'prices' => ['array', 'max:200'],
            'prices.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('is_refillable', true)->whereNull('deleted_at')],
            'prices.*.price' => ['required', 'numeric', 'min:0.01', 'max:999999', 'decimal:0,2'],
        ], [
            'prices.*.product_id.required' => 'Elige el producto.',
            'prices.*.product_id.distinct' => 'Este producto está repetido.',
            'prices.*.price.*' => 'Escribe un precio mayor a 0, con máximo 2 decimales.',
        ])['prices'] ?? [];
    }

    private function syncPrices(Aroma $aroma, ?array $prices): void
    {
        if ($prices === null) {
            return;
        }

        $aroma->prices()->whereNotIn('product_id', array_column($prices, 'product_id'))->delete();

        foreach ($prices as $row) {
            AromaPrice::updateOrCreate(['aroma_id' => $aroma->id, 'product_id' => $row['product_id']], ['price' => $row['price']]);
        }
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

        foreach ($data['bottles'] ?? [] as $i => $row) {
            if ($row['location'] === 'terminado' && (float) $row['grams'] > 0 && empty($row['remove'])) {
                throw ValidationException::withMessages(["bottles.{$i}.grams" => 'Un frasco terminado va con 0 g. Si todavía tiene, cambia su lugar.']);
            }
        }

        $branchId = BranchAccess::operatingId($request, $data['branch_id'] ?? null);
        BranchAccess::ensure($request->user(), $branchId);

        return [$branchId, $data['bottles'] ?? []];
    }

    /** Crea, ajusta o da de baja los frascos de la fragancia en la sucursal. Devuelve el aviso si uno pasó a "En uso". */
    private function syncBottles(Aroma $aroma, ?int $branchId, array $bottles, FragranceStockService $stock, int $userId): ?string
    {
        if (! $branchId) {
            return null;
        }

        $finished = false;

        foreach ($bottles as $row) {
            $existing = ! empty($row['id'])
                ? FragranceBottle::query()->where('aroma_id', $aroma->id)->where('branch_id', $branchId)->find($row['id'])
                : null;

            if ($existing) {
                if (! empty($row['remove'])) {
                    $stock->removeBottle($existing, $userId);

                    continue;
                }

                $finished = $finished || ($existing->location === 'en_uso' && $row['location'] === 'terminado')
                    || ($row['location'] === 'en_uso' && (float) $row['grams'] <= 0);
                $existing->update(['location' => $row['location'], 'notes' => $row['notes'] ?? null]);
                $stock->setGrams($existing, (float) $row['grams'], 'Gramos pesados en báscula', $userId);
            } elseif (empty($row['remove'])) {
                $stock->addBottle($branchId, $aroma->id, $row['location'], (float) $row['grams'], $row['notes'] ?? null, $userId);
            }
        }

        // Lo que estaba en uso quedó en 0 g o se marcó terminado: entra el siguiente.
        $empty = FragranceBottle::query()->where('branch_id', $branchId)->where('aroma_id', $aroma->id)
            ->where('location', 'en_uso')->where('grams', '<=', 0)->exists();

        return $finished || $empty ? $stock->refillInUse($branchId, $aroma->id, $userId) : null;
    }

    private function validated(Request $request, ?Aroma $aroma = null): array
    {
        // El fijador no sigue las claves M / F / MF: puede llevar letras y números (ej. FIJ).
        $codeFormat = $request->input('gender') === Aroma::FIXATIVE ? 'regex:/^[A-Z0-9-]+$/i' : 'regex:/^(MF|M|F)\d+$/i';

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', $codeFormat, Rule::unique('aromas', 'code')->ignore($aroma?->id)],
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::in(array_keys(Aroma::GENDERS))],
            'is_active' => ['boolean'],
        ], [
            'code.regex' => $request->input('gender') === Aroma::FIXATIVE
                ? 'La clave solo puede llevar letras, números y guiones (ej. FIJ).'
                : 'La clave debe ser M, F o MF seguida de números (ej. M1092).',
        ]);

        $data['code'] = strtoupper($data['code']);
        $data['name'] = mb_strtoupper($data['name']);

        return $data;
    }
}
