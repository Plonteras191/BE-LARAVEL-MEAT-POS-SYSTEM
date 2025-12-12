<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockAdjustment extends Model
{
    use HasFactory;

    protected $table = 'stock_adjustments';
    protected $primaryKey = 'adjustment_id';

    protected $fillable = [
        'product_id',
        'quantity_change',
        'reason',
        'notes',
        'adjustment_date',
    ];

    protected $casts = [
        'quantity_change' => 'decimal:2',
        'adjustment_date' => 'datetime',
    ];

    /**
     * Get the product that owns the stock adjustment.
     */
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }
}
