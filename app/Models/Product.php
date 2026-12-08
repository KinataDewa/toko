<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = ['nama','kategori','barcode','satuan_dasar','boleh_desimal','stok','stok_minimum','harga_beli','aktif'];

    protected $casts = ['boleh_desimal' => 'boolean', 'aktif' => 'boolean'];

    public function units() { return $this->hasMany(ProductUnit::class); }
}
