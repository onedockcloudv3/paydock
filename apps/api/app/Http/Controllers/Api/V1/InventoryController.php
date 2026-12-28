<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\InventoryLevel;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\PaydockPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'inventory.view'), 403);
        $query = InventoryLevel::query()
            ->where('business_id', $request->user()->business_id)
            ->with(['product:id,name,sku,barcode,price', 'branch:id,name,code']);
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->boolean('low_stock')) {
            $query->whereColumn('quantity', '<=', 'reorder_level')->where('reorder_level', '>', 0);
        }

        return response()->json(['inventory' => $query->orderBy('branch_id')->paginate(min((int) $request->query('per_page', 50), 100))]);
    }

    public function adjust(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'inventory.manage'), 403);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity_change' => ['required', 'numeric', 'not_in:0', 'between:-999999999,999999999'],
            'reason' => ['nullable', 'string', 'max:190'],
            'reorder_level' => ['sometimes', 'numeric', 'min:0', 'max:999999999'],
        ]);

        abort_unless(Branch::where('business_id', $request->user()->business_id)->whereKey($data['branch_id'])->exists(), 404);
        $product = Product::where('business_id', $request->user()->business_id)->whereKey($data['product_id'])->firstOrFail();
        abort_unless($product->track_inventory, 422, 'Inventory tracking is disabled for this product.');

        $result = DB::transaction(function () use ($request, $data, $product) {
            $level = InventoryLevel::firstOrCreate(
                ['business_id' => $request->user()->business_id, 'branch_id' => $data['branch_id'], 'product_id' => $product->id],
                ['quantity' => 0, 'reorder_level' => 0],
            );
            $level = InventoryLevel::whereKey($level->id)->lockForUpdate()->firstOrFail();
            $newQuantity = (float) $level->quantity + (float) $data['quantity_change'];
            abort_if($newQuantity < 0, 422, 'This adjustment would make stock negative.');
            $level->quantity = $newQuantity;
            if (array_key_exists('reorder_level', $data)) {
                $level->reorder_level = $data['reorder_level'];
            }
            $level->save();

            $movement = StockMovement::create([
                'business_id' => $request->user()->business_id,
                'branch_id' => $data['branch_id'],
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'movement_type' => $data['quantity_change'] > 0 ? 'adjustment_in' : 'adjustment_out',
                'quantity_change' => $data['quantity_change'],
                'quantity_after' => $level->quantity,
                'reason' => $data['reason'] ?? null,
            ]);

            return ['level' => $level->load(['product:id,name,sku', 'branch:id,name,code']), 'movement' => $movement];
        });

        return response()->json($result);
    }

    public function movements(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'inventory.view'), 403);
        $query = StockMovement::query()->where('business_id', $request->user()->business_id)
            ->with(['product:id,name,sku', 'branch:id,name,code', 'user:id,name']);
        if ($request->filled('branch_id')) $query->where('branch_id', $request->integer('branch_id'));
        if ($request->filled('product_id')) $query->where('product_id', $request->integer('product_id'));

        return response()->json(['movements' => $query->latest()->paginate(min((int) $request->query('per_page', 50), 100))]);
    }
}
