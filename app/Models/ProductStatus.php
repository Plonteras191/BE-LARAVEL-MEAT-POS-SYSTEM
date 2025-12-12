<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductStatus extends Model
{
    protected $table = 'product_status';
    protected $primaryKey = 'product_id';

    // This is a view, so no timestamps
    public $timestamps = false;

    // View is read-only
    public $incrementing = false;

    protected $casts = [
        'weight' => 'decimal:2',
        'price' => 'decimal:2',
        'stock_alert' => 'decimal:2',
        'expiry_date' => 'date',
        'is_deleted' => 'boolean',
    ];
}
