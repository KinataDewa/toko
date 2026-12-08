<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockLot extends Model
{
    protected $fillable = [
        'product_id', 'stock_movement_id', 'harga_beli', 'qty_awal', 'qty_sisa',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}