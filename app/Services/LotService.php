<?php

namespace App\Services;

use App\Models\StockLot;

class LotService
{
    /**
     * Stok masuk -> satu lot baru dengan harga belinya sendiri.
     * Kalau stok sebelumnya minus, bagian yang menutup minus itu tidak dibuatkan lot.
     */
    public static function masuk(int $productId, float $qty, float $hargaBeli, float $stokSesudah, ?int $movementId = null): void
    {
        $sisa = round(min($qty, max(0.0, $stokSesudah)), 3);
        if ($sisa <= 0) {
            return;
        }

        StockLot::create([
            'product_id' => $productId,
            'stock_movement_id' => $movementId,
            'harga_beli' => $hargaBeli,
            'qty_awal' => $sisa,
            'qty_sisa' => $sisa,
        ]);
    }

    /**
     * Barang keluar -> ambil dari lot paling lama dulu.
     * Kalau lot tidak cukup (stok minus), sisanya dihitung dengan harga cadangan.
     *
     * @return array{modal: float, bagian: array<int, array{stock_lot_id: ?int, qty: float, harga_beli: float}>}
     */
    public static function keluar(int $productId, float $qty, float $hargaCadangan): array
    {
        $sisa = round($qty, 3);
        $modal = 0.0;
        $bagian = [];

        $lots = StockLot::where('product_id', $productId)
            ->where('qty_sisa', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($lots as $lot) {
            if ($sisa <= 0.0004) {
                break;
            }

            $ambil = round(min($sisa, (float) $lot->qty_sisa), 3);
            $lot->qty_sisa = round((float) $lot->qty_sisa - $ambil, 3);
            $lot->save();

            $modal += $ambil * (float) $lot->harga_beli;
            $bagian[] = [
                'stock_lot_id' => $lot->id,
                'qty' => $ambil,
                'harga_beli' => (float) $lot->harga_beli,
            ];
            $sisa = round($sisa - $ambil, 3);
        }

        if ($sisa > 0.0004) {
            $modal += $sisa * $hargaCadangan;
            $bagian[] = [
                'stock_lot_id' => null,
                'qty' => $sisa,
                'harga_beli' => $hargaCadangan,
            ];
        }

        return ['modal' => $modal, 'bagian' => $bagian];
    }

    /**
     * Pembatalan -> kembalikan ke lot asalnya.
     * Kalau lot asal sudah tidak ada (atau barang diambil lewat harga cadangan),
     * dibuatkan lot baru dengan harga beli yang sama.
     *
     * @param iterable<object{stock_lot_id: ?int, qty: float|string, harga_beli: float|string}> $bagian
     */
    public static function kembalikan(int $productId, iterable $bagian): void
    {
        foreach ($bagian as $b) {
            $qty = round((float) $b->qty, 3);
            $lot = $b->stock_lot_id ? StockLot::lockForUpdate()->find($b->stock_lot_id) : null;

            if ($lot) {
                $lot->qty_sisa = round((float) $lot->qty_sisa + $qty, 3);
                $lot->save();
            } else {
                StockLot::create([
                    'product_id' => $productId,
                    'harga_beli' => (float) $b->harga_beli,
                    'qty_awal' => $qty,
                    'qty_sisa' => $qty,
                ]);
            }
        }
    }
}