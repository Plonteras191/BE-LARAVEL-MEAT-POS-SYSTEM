<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';
    protected $primaryKey = 'product_id';

    protected $fillable = [
        'type',
        'category_id',
        'supplier',
        'weight',
        'price',
        'expiry_date',
        'stock_alert',
        'is_deleted',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
        'price' => 'decimal:2',
        'stock_alert' => 'decimal:2',
        'expiry_date' => 'date',
        'is_deleted' => 'boolean',
    ];

    /**
     * Get the category that owns the product.
     */
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'category_id');
    }

    /**
     * Get the sale items for the product.
     */
    public function saleItems()
    {
        return $this->hasMany(SaleItem::class, 'product_id', 'product_id');
    }

    /**
     * Get the stock adjustments for the product.
     */
    public function stockAdjustments()
    {
        return $this->hasMany(StockAdjustment::class, 'product_id', 'product_id');
    }
}
