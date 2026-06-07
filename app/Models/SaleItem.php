<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $table = 'sale_items';

    protected $fillable = [
        'sale_id',
        'product_id',
        'qty',
        'price',
        'subtotal_before_discount',
        'discount_type',
        'discount_value',
        'discount_amount',
        'subtotal',
    ];

    protected $casts = [
        'qty' => 'integer',
        'price' => 'integer',
        'subtotal_before_discount' => 'integer',
        'discount_value' => 'integer',
        'discount_amount' => 'integer',
        'subtotal' => 'integer',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
