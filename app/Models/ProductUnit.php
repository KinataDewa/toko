<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductUnit extends Model
{
    protected $fillable = ['product_id', 'nama', 'isi', 'harga_grosir'];

    public function product() { return $this->belongsTo(Product::class); }
    public function prices() { return $this->hasMany(ProductPrice::class)->orderBy('min_qty'); }
    public function grosirPrices() { return $this->hasMany(ProductGrosirPrice::class, 'product_unit_id')->orderBy('min_qty'); }
}