<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\PaydockPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'products.view'), 403);

        $query = Product::query()->where('business_id', $request->user()->business_id);
        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(fn ($q) => $q->where('name', 'ilike', "%{$term}%")
                ->orWhere('sku', 'ilike', "%{$term}%")
                ->orWhere('barcode', 'ilike', "%{$term}%"));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->boolean('active_only', true)) {
            $query->where('is_active', true);
        }

        return response()->json([
            'products' => $query->with('inventoryLevels: id,product_id,branch_id,quantity,reorder_level')
                ->orderBy('name')->paginate(min((int) $request->query('per_page', 25), 100)),
        ]);
    }

    public function store(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'products.manage'), 403);
        $data = $this->validated($request);
        $product = Product::create([...$data, 'business_id' => $request->user()->business_id]);

        return response()->json(['product' => $product], 201);
    }

    public function update(Request $request, Product $product, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($product->business_id === $request->user()->business_id, 404);
        abort_unless($permissions->allows($request->user(), 'products.manage'), 403);
        $product->update($this->validated($request, $product));

        return response()->json(['product' => $product->refresh()]);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $businessId = $request->user()->business_id;
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['required', 'string', 'max:64', Rule::unique('products', 'sku')->where('business_id', $businessId)->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->where('business_id', $businessId)->ignore($product?->id)],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'track_inventory' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
