<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = ['nama', 'telepon', 'alamat', 'limit_kasbon', 'aktif'];

    protected $casts = [
        'aktif' => 'boolean',
    ];

    protected static function booted(): void
    {
        // kode dibuat otomatis dari nomor urut, juga untuk pelanggan yang ditambah lewat Kasir
        static::created(function (Customer $c) {
            $c->forceFill(['kode' => self::buatKode($c->id)])->saveQuietly();
        });
    }

    public static function buatKode(int $id): string
    {
        return 'PLG-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function payments()
    {
        return $this->hasMany(DebtPayment::class);
    }

    // total sisa utang dari semua transaksi kasbon yang belum lunas
    public function getSisaUtangAttribute(): float
    {
        return (float) $this->sales()->where('status', 'selesai')->sum('piutang');
    }
}