<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\StoreProductVariantRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateProductVariantInventoryRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateProductVariantRequest;
use App\Models\ProductVariant;
use App\Services\Ecommerce\ProductVariantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductVariantController extends Controller
{
    use ResourceIndexFallbacks;

    public function index(Request $request): View
    {
        $query = ProductVariant::with(['product'])->withLiveStock();

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('sku', 'like', "%{$term}%")
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$term}%"));
            });
        }

        return view('admin.ecommerce.variants.index', [
            'variants' => $query->latest()->paginate(25)->withQueryString(),
        ]);
    }

    public function store(StoreProductVariantRequest $request, ProductVariantService $variants): RedirectResponse
    {
        $variants->create($request->validated());

        return back()->with('success', 'Variant created successfully.');
    }

    public function update(UpdateProductVariantRequest $request, ProductVariant $variant, ProductVariantService $variants): RedirectResponse
    {
        $validated = $request->validated();
        $syncInventory = array_key_exists('track_stock', $validated) || array_key_exists('low_stock_threshold', $validated);
        $variants->update($variant, $validated, $syncInventory);

        return back()->with('success', 'Variant updated successfully.');
    }

    public function updateInventory(UpdateProductVariantInventoryRequest $request, ProductVariant $variant, ProductVariantService $variants): RedirectResponse
    {
        $variants->updateInventory($variant, $request->validated());

        return back()->with('success', 'Variant inventory updated successfully.');
    }

    public function destroy(ProductVariant $variant, ProductVariantService $variants): RedirectResponse
    {
        $variants->delete($variant);

        return back()->with('success', 'Variant deleted successfully.');
    }
}
