<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aroma;
use App\Models\FragranceBottle;
use App\Models\FragranceLocationOrder;
use App\Models\FragranceMovement;
use App\Models\Sale;
use App\Support\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fragancias: catálogo (clave, nombre, tipo) e inventario de frascos por sucursal
 * con los gramos que les quedan, en una sola pantalla.
 */
class FragranceInventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $branches = BranchAccess::branches($user);
        $branchId = BranchAccess::filterId($request) ?? BranchAccess::operatingId($request);
        $search = $request->string('search')->trim()->toString();
        $gender = $request->string('gender')->toString();
        $show = $request->string('show')->toString(); // '' | stock | empty | pending | inactive

        $bottles = FragranceBottle::query()
            ->where('branch_id', $branchId ?? 0)
            ->orderBy('id')
            ->get(['id', 'aroma_id', 'location', 'grams', 'notes'])
            ->groupBy('aroma_id');

        $rows = Aroma::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")))
            ->when(array_key_exists($gender, Aroma::GENDERS), fn ($q) => $q->where('gender', $gender))
            ->orderByRaw("FIELD(gender, 'F', 'M', 'MF')")
            ->orderByRaw('CAST(SUBSTRING(code, IF(code LIKE "MF%", 3, 2)) AS UNSIGNED)')
            ->get(['id', 'code', 'name', 'gender', 'is_active'])
            ->map(function (Aroma $a) use ($bottles) {
                $list = ($bottles[$a->id] ?? collect())->sortBy(fn ($b) => $b->location === 'terminado')->values();
                $current = $list->where('location', '!=', 'terminado');

                return [
                    'id' => $a->id,
                    'code' => $a->code,
                    'name' => $a->name,
                    'gender' => $a->gender,
                    'is_active' => $a->is_active,
                    'bottles' => $list,
                    'by_location' => collect(FragranceBottle::LOCATIONS)->map(fn ($label, $key) => $list->where('location', $key)->count()),
                    'count' => $current->count(),
                    'grams' => round($list->sum('grams'), 2),
                    // Frascos sin gramos capturados: no dejan rellenar.
                    'pending' => $current->where('grams', '<=', 0)->count(),
                ];
            })
            ->filter(fn ($r) => match ($show) {
                'stock' => $r['grams'] > 0,
                'empty' => $r['grams'] <= 0,
                'pending' => $r['pending'] > 0,
                'inactive' => ! $r['is_active'],
                default => $r['is_active'] || $r['count'] > 0,
            })
            ->values();

        return Inertia::render('admin/pos/fragrances/Index', [
            'rows' => $rows,
            'locations' => FragranceBottle::LOCATIONS,
            'locationOrder' => FragranceLocationOrder::ordered(),
            'genders' => Aroma::GENDERS,
            'branches' => $branches,
            'canAllBranches' => BranchAccess::all($user),
            'branchId' => $branchId,
            'filters' => ['search' => $search, 'gender' => $gender, 'show' => $show, 'branch_id' => $branchId],
            'summary' => [
                'bottles' => $rows->sum('count'),
                'grams' => round($rows->sum('grams'), 2),
                'pending' => $rows->sum('pending'),
                'empty' => $rows->filter(fn ($r) => $r['bottles']->isNotEmpty() && $r['grams'] <= 0)->count(),
            ],
            'canEdit' => $user->can('inventory.entry'),
            'canMovements' => $user->can('inventory.movements'),
            'canCreateAroma' => $user->can('fragancias.create'),
            'canEditAroma' => $user->can('fragancias.edit'),
            'canDeleteAroma' => $user->can('fragancias.delete'),
        ]);
    }

    /** Guarda el orden de uso de los lugares (sin "En uso", que siempre es el 1). */
    public function updateOrder(Request $request): RedirectResponse
    {
        $sortable = FragranceLocationOrder::sortable();

        $data = $request->validate([
            'order' => ['required', 'array', 'size:'.count($sortable)],
            'order.*' => ['required', 'string', 'distinct', Rule::in($sortable)],
        ], [
            'order.*' => 'Cada lugar debe tener un número distinto.',
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_values($data['order']) as $i => $location) {
                FragranceLocationOrder::updateOrCreate(['location' => $location], ['position' => $i + 2]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Orden de uso guardado.']);

        return back();
    }

    public function movements(Request $request): Response
    {
        $user = $request->user();
        $branchId = BranchAccess::filterId($request);
        $aromaId = $request->integer('aroma_id') ?: null;

        $movements = FragranceMovement::query()
            ->tap(fn ($q) => BranchAccess::scope($q, $branchId))
            ->when($aromaId, fn ($q, $id) => $q->where('aroma_id', $id))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->with(['aroma:id,code,name', 'user:id,name', 'reference'])
            ->latest('id')
            ->paginate(40)
            ->withQueryString()
            ->through(fn (FragranceMovement $m) => [
                'id' => $m->id,
                'date' => $m->created_at?->toIso8601String(),
                'aroma' => $m->aroma?->only(['id', 'code', 'name']),
                'bottle_id' => $m->fragrance_bottle_id,
                'type' => $m->type,
                'type_label' => $m->type_label,
                'grams' => $m->grams,
                'grams_before' => $m->grams_before,
                'grams_after' => $m->grams_after,
                'user' => $m->user?->name,
                'notes' => $m->notes,
                'sale' => $m->reference_type === (new Sale)->getMorphClass() && $m->reference
                    ? ['id' => $m->reference->id, 'folio' => $m->reference->folio]
                    : null,
            ]);

        return Inertia::render('admin/pos/fragrances/Movements', [
            'movements' => $movements,
            'aromas' => Aroma::query()->orderBy('code')->get(['id', 'code', 'name']),
            'types' => FragranceMovement::TYPES,
            'branches' => BranchAccess::branches($user),
            'canAllBranches' => BranchAccess::all($user),
            'filters' => ['branch_id' => $branchId, 'aroma_id' => $aromaId, 'type' => $request->string('type')->toString()],
        ]);
    }
}
