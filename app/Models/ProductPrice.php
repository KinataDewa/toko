<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductPrice extends Model
{
    protected $fillable = ['product_unit_id','min_qty','harga'];

    public function unit() { return $this->belongsTo(ProductUnit::class, 'product_unit_id'); }
}
