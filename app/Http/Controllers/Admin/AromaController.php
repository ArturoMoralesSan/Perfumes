<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aroma;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo de fragancias (clave + nombre).
 */
class AromaController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $gender = $request->string('gender')->toString();

        $aromas = Aroma::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")))
            ->when($gender !== '', fn ($q) => $q->where('gender', $gender))
            ->withSum(['saleItems as units_sold' => fn ($q) => $q->whereHas('sale', fn ($s) => $s->where('status', '!=', 'cancelled'))], 'quantity')
            ->orderBy('gender')
            ->orderByRaw('CAST(SUBSTRING(code, LENGTH(gender) + 1) AS UNSIGNED)')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('admin/aromas/Index', [
            'aromas' => $aromas,
            'filters' => ['search' => $search, 'gender' => $gender],
            'genders' => Aroma::GENDERS,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/aromas/Form', ['aroma' => null, 'genders' => Aroma::GENDERS]);
    }

    public function store(Request $request): RedirectResponse
    {
        Aroma::create($this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fragancia creada correctamente.']);

        return redirect()->route('admin.aromas.index');
    }

    public function edit(Aroma $aroma): Response
    {
        return Inertia::render('admin/aromas/Form', ['aroma' => $aroma, 'genders' => Aroma::GENDERS]);
    }

    public function update(Request $request, Aroma $aroma): RedirectResponse
    {
        $aroma->update($this->validated($request, $aroma));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fragancia actualizada correctamente.']);

        return redirect()->route('admin.aromas.index');
    }

    public function destroy(Aroma $aroma): RedirectResponse
    {
        if ($aroma->saleItems()->exists()) {
            $aroma->update(['is_active' => false]);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'La fragancia tiene ventas; se desactivó en lugar de eliminarse.']);
        } else {
            $aroma->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Fragancia eliminada.']);
        }

        return redirect()->route('admin.aromas.index');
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
