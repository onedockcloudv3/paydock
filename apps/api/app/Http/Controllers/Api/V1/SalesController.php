<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\InventoryLevel;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\PaydockPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SalesController extends Controller
{
    public function index(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'pos.access'), 403);

        $query = Order::query()
            ->where('business_id', $request->user()->business_id)
            ->with(['branch:id,name,code', 'items'])
            ->latest();

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        return response()->json([
            'orders' => $query->paginate(min(max((int) $request->query('per_page', 25), 1), 100)),
        ]);
    }

    public function show(Request $request, Order $order, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($order->business_id === $request->user()->business_id, 404);
        abort_unless($permissions->allows($request->user(), 'pos.access'), 403);

        return response()->json(['order' => $order->load(['items', 'branch:id,name,code', 'user:id,name'])]);
    }

    public function store(Request $request, PaydockPermissions $permissions): JsonResponse
    {
        abort_unless($permissions->allows($request->user(), 'pos.access'), 403);

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'idempotency_key' => ['required', 'uuid'],
            'discount_type' => ['nullable', 'in:amount,percent'],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ]);

        $businessId = $request->user()->business_id;
        $branch = Branch::query()->where('business_id', $businessId)
            ->where('is_active', true)->whereKey($data['branch_id'])->firstOrFail();

        // Idempotency is checked before recalculation so retries never deduct stock twice.
        $existing = Order::query()->where('business_id', $businessId)
            ->where('idempotency_key', $data['idempotency_key'])->with('items')->first();
        if ($existing) {
            return response()->json(['order' => $existing, 'replayed' => true], 200);
        }

        $order = DB::transaction(function () use ($request, $data, $businessId, $branch) {
            $ids = collect($data['items'])->pluck('product_id')->map(fn ($id) => (int) $id)->sort()->values();
            $products = Product::query()->where('business_id', $businessId)
                ->where('is_active', true)->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            abort_if($products->count() !== $ids->count(), 422, 'One or more products are unavailable.');

            $prepared = [];
            $subtotalCents = 0;
            foreach ($data['items'] as $item) {
                $product = $products->get((int) $item['product_id']);
                $quantity = (float) $item['quantity'];
                $lineSubtotalCents = (int) round(((float) $product->price) * $quantity * 100);
                $subtotalCents += $lineSubtotalCents;
                $prepared[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'subtotal_cents' => $lineSubtotalCents,
                ];
            }

            $discountType = $data['discount_type'] ?? 'amount';
            $discountValue = (float) ($data['discount_value'] ?? 0);
            $discountCents = $discountType === 'percent'
                ? (int) round($subtotalCents * min(100, $discountValue) / 100)
                : (int) round(min($subtotalCents, $discountValue * 100));
            $discountCents = min($subtotalCents, max(0, $discountCents));

            $lineRows = [];
            $taxTotalCents = 0;
            $discountAllocated = 0;
            $lastIndex = count($prepared) - 1;

            foreach ($prepared as $index => $line) {
                $lineDiscount = $index === $lastIndex
                    ? $discountCents - $discountAllocated
                    : ($subtotalCents > 0 ? (int) round($discountCents * $line['subtotal_cents'] / $subtotalCents) : 0);
                $discountAllocated += $lineDiscount;
                $taxableCents = max(0, $line['subtotal_cents'] - $lineDiscount);
                $taxCents = (int) round($taxableCents * (float) $line['product']->tax_rate / 100);
                $taxTotalCents += $taxCents;
                $lineRows[] = [
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'sku' => $line['product']->sku,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['product']->price,
                    'tax_rate' => $line['product']->tax_rate,
                    'line_subtotal' => number_format($line['subtotal_cents'] / 100, 2, '.', ''),
                    'discount_amount' => number_format($lineDiscount / 100, 2, '.', ''),
                    'tax_amount' => number_format($taxCents / 100, 2, '.', ''),
                    'line_total' => number_format(($taxableCents + $taxCents) / 100, 2, '.', ''),
                ];
            }

            $order = Order::create([
                'business_id' => $businessId,
                'branch_id' => $branch->id,
                'user_id' => $request->user()->id,
                'order_number' => 'PD-'.now()->format('ymd').'-'.Str::upper(Str::random(8)),
                'idempotency_key' => $data['idempotency_key'],
                'status' => 'completed',
                // Payment capture is deliberately separate; this is not marked paid.
                'payment_status' => 'pending',
                'currency' => $request->user()->business->currency ?? 'GBP',
                'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
                'discount_total' => number_format($discountCents / 100, 2, '.', ''),
                'tax_total' => number_format($taxTotalCents / 100, 2, '.', ''),
                'total' => number_format(($subtotalCents - $discountCents + $taxTotalCents) / 100, 2, '.', ''),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($lineRows as $row) {
                $order->items()->create($row);
            }

            foreach ($prepared as $line) {
                $product = $line['product'];
                if (!$product->track_inventory) {
                    continue;
                }

                $level = InventoryLevel::firstOrCreate(
                    ['business_id' => $businessId, 'branch_id' => $branch->id, 'product_id' => $product->id],
                    ['quantity' => 0, 'reorder_level' => 0],
                );
                $level = InventoryLevel::query()->whereKey($level->id)->lockForUpdate()->firstOrFail();
                $quantityAfter = (float) $level->quantity - $line['quantity'];
                abort_if($quantityAfter < 0, 422, 'Insufficient stock for '.$product->name.'. Available: '.$level->quantity);
                $level->quantity = $quantityAfter;
                $level->save();

                StockMovement::create([
                    'business_id' => $businessId,
                    'branch_id' => $branch->id,
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'movement_type' => 'sale_out',
                    'quantity_change' => -$line['quantity'],
                    'quantity_after' => $level->quantity,
                    'reason' => 'Sale '.$order->order_number,
                ]);
            }

            return $order->load(['items', 'branch:id,name,code', 'user:id,name']);
        }, 3);

        return response()->json(['order' => $order, 'replayed' => false], 201);
    }
}
