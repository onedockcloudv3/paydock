<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $fillable = [
        'business_id', 'branch_id', 'product_id', 'user_id',
        'movement_type', 'quantity_change', 'quantity_after', 'reason',
    ];

    protected function casts(): array
    {
        return ['quantity_change' => 'decimal:3', 'quantity_after' => 'decimal:3'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
