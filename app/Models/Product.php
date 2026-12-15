<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = ['nama','kategori','barcode','satuan_dasar','boleh_desimal','stok','stok_minimum','harga_beli','aktif'];

    protected $casts = ['boleh_desimal' => 'boolean', 'aktif' => 'boolean'];

    public function units() { return $this->hasMany(ProductUnit::class); }

    public function saleItems() { return $this->hasMany(SaleItem::class); }

    public function stockMovements() { return $this->hasMany(StockMovement::class); }

    public function stockLots() { return $this->hasMany(StockLot::class); }
}
