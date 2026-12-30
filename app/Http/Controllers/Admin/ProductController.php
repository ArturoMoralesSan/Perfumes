<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SaleItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo de productos (perfumería).
 */
class ProductController extends Controller
{
    public const UNITS = ['pza' => 'Pieza', 'g' => 'Gramo', 'ml' => 'Mililitro'];

    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $products = Product::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")))
            ->withSum('branchStocks as total_stock', 'stock')
            ->orderBy('category')
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('admin/products/Index', [
            'products' => $products,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/products/Form', [
            'product' => null,
            'categories' => $this->categories(),
            'units' => self::UNITS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);

        Product::create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto creado correctamente.']);

        return redirect()->route('admin.products.index');
    }

    public function show(Product $product): RedirectResponse
    {
        return redirect()->route('admin.products.edit', $product);
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('admin/products/Form', [
            'product' => $product,
            'categories' => $this->categories(),
            'units' => self::UNITS,
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);

        if ($product->name !== $data['name']) {
            $data['slug'] = $this->uniqueSlug($data['name'], $product->id);
        }

        $product->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto actualizado correctamente.']);

        return redirect()->route('admin.products.index');
    }

    /**
     * Cambia el campo "Rellenable" desde la lista de productos.
     */
    public function toggleRefillable(Request $request, Product $product): RedirectResponse
    {
        $value = $request->validate(['is_refillable' => ['required', 'boolean']])['is_refillable'];

        $product->update(['is_refillable' => $value]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $value
                ? "{$product->name}: rellenable (pedirá fragancia al vender)."
                : "{$product->name}: producto cerrado (se vende sin fragancia).",
        ]);

        return back();
    }

    public function destroy(Product $product): RedirectResponse
    {
        // Con ventas registradas solo se desactiva para conservar el historial.
        if (SaleItem::query()->where('product_id', $product->id)->exists() || $product->movements()->exists()) {
            $product->update(['is_active' => false]);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'El producto tiene historial; se desactivó en lugar de eliminarse.']);
        } else {
            $product->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto eliminado correctamente.']);
        }

        return redirect()->route('admin.products.index');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:50', Rule::unique('products', 'code')->ignore($product?->id)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', Rule::in(array_keys(self::UNITS))],
            'price' => ['required', 'numeric', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'is_refillable' => ['boolean'],
            // Rellenable (salvo los que se venden por gramo): gramos de fragancia obligatorios.
            'fragrance_grams' => [
                Rule::requiredIf(fn () => $request->boolean('is_refillable') && $request->input('unit') !== 'g'),
                'nullable', 'numeric', 'max:10000',
                Rule::when($request->boolean('is_refillable') && $request->input('unit') !== 'g', ['gt:0'], ['min:0']),
            ],
            // Opcional: 0 = no lleva perfumol.
            'perfumol_grams' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'track_stock' => ['boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ], [
            'fragrance_grams.required' => 'Escribe los gramos de fragancia que lleva cada pieza.',
            'fragrance_grams.gt' => 'Un producto rellenable debe llevar más de 0 g de fragancia.',
        ]);

        $data['fragrance_grams'] = (float) ($data['fragrance_grams'] ?? 0);

        $data['perfumol_grams'] = (float) ($data['perfumol_grams'] ?? 0);

        return $data;
    }

    private function categories()
    {
        return Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'producto';
        $slug = $base;
        $i = 2;

        while (Product::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
