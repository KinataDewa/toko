<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function create()
    {
        $products = Product::where('aktif', true)
            ->with(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices'])
            ->orderBy('nama')
            ->get()
            ->map(function ($p) {
                $units = $p->units->filter(fn ($u) => $u->prices->isNotEmpty());

                return [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'kategori' => $p->kategori,
                    'barcode' => $p->barcode,
                    'satuan_dasar' => $p->satuan_dasar,
                    'boleh_desimal' => (bool) $p->boleh_desimal,
                    'stok' => (float) $p->stok,
                    'units' => $units->map(fn ($u) => [
                        'id' => $u->id,
                        'nama' => $u->nama,
                        'isi' => (float) $u->isi,
                        'prices' => $u->prices->map(fn ($pr) => [
                            'min_qty' => (float) $pr->min_qty,
                            'harga' => (float) $pr->harga,
                        ])->values(),
                    ])->values(),
                ];
            })
            ->filter(fn ($p) => $p['units']->isNotEmpty())
            ->values();

        return view('sales.create', compact('products'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'metode_bayar' => 'required|in:tunai,qris,transfer',
            'bayar' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.unit_id' => 'required|integer|exists:product_units,id',
            'items.*.jumlah' => 'required|numeric|gt:0',
        ], [
            'items.required' => 'Keranjang masih kosong.',
            'items.*.jumlah.gt' => 'Jumlah barang harus lebih dari 0.',
            'items.*.jumlah.required' => 'Jumlah barang wajib diisi.',
        ]);

        // gabungkan baris yang produk dan satuannya sama
        $lines = [];
        foreach ($data['items'] as $row) {
            $key = $row['product_id'] . '-' . $row['unit_id'];
            if (! isset($lines[$key])) {
                $lines[$key] = [
                    'product_id' => (int) $row['product_id'],
                    'unit_id' => (int) $row['unit_id'],
                    'jumlah' => 0.0,
                ];
            }
            $lines[$key]['jumlah'] += (float) $row['jumlah'];
        }

        $sale = DB::transaction(function () use ($data, $lines, $request) {
            $products = [];   // model produk (terkunci)
            $stok = [];       // stok berjalan per produk
            $prepared = [];
            $total = 0.0;

            foreach ($lines as $line) {
                $pid = $line['product_id'];

                if (! isset($products[$pid])) {
                    $product = Product::lockForUpdate()->find($pid);
                    if (! $product || ! $product->aktif) {
                        throw ValidationException::withMessages([
                            'items' => 'Ada produk yang tidak ditemukan atau sudah dinonaktifkan.',
                        ]);
                    }
                    $products[$pid] = $product;
                    $stok[$pid] = (float) $product->stok;
                }
                $product = $products[$pid];

                $unit = ProductUnit::with('prices')->where('product_id', $pid)->find($line['unit_id']);
                if (! $unit || $unit->prices->isEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => "Satuan atau harga untuk {$product->nama} belum diatur.",
                    ]);
                }

                $jumlah = round($line['jumlah'], 3);
                $isi = (float) $unit->isi;
                $qtyDasar = round($jumlah * $isi, 3);

                if (! $product->boleh_desimal && abs($qtyDasar - round($qtyDasar)) > 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "{$product->nama}: jumlah harus bilangan bulat (produk ini tidak boleh desimal).",
                    ]);
                }

                // harga bertingkat: pakai tingkat tertinggi yang sudah terpenuhi
                $harga = (float) $unit->prices->first()->harga;
                foreach ($unit->prices as $p) {
                    if ($jumlah + 0.0000001 >= (float) $p->min_qty) {
                        $harga = (float) $p->harga;
                    }
                }

                $subtotal = (float) round($harga * $jumlah);
                $sebelum = $stok[$pid];
                $sesudah = round($sebelum - $qtyDasar, 3);
                $stok[$pid] = $sesudah;
                $total += $subtotal;

                $prepared[] = [
                    'product' => $product,
                    'unit' => $unit,
                    'jumlah' => $jumlah,
                    'isi' => $isi,
                    'qty_dasar' => $qtyDasar,
                    'harga' => $harga,
                    'subtotal' => $subtotal,
                    'sebelum' => $sebelum,
                    'sesudah' => $sesudah,
                ];
            }

            // pembayaran
            $bayar = isset($data['bayar']) ? (float) $data['bayar'] : 0.0;
            if ($data['metode_bayar'] === 'tunai') {
                if ($bayar + 0.0001 < $total) {
                    throw ValidationException::withMessages([
                        'bayar' => 'Uang bayar kurang dari total belanja.',
                    ]);
                }
                $kembalian = $bayar - $total;
            } else {
                $bayar = $total;
                $kembalian = 0.0;
            }

            $sale = Sale::create([
                'invoice' => 'TMP-' . Str::random(16),
                'user_id' => $request->user()->id,
                'metode_bayar' => $data['metode_bayar'],
                'total' => $total,
                'bayar' => $bayar,
                'kembalian' => $kembalian,
                'status' => 'selesai',
            ]);
            $sale->update([
                'invoice' => sprintf('INV-%s-%04d', now()->format('ymd'), $sale->id),
            ]);

            foreach ($prepared as $row) {
                $sale->items()->create([
                    'product_id' => $row['product']->id,
                    'nama' => $row['product']->nama,
                    'satuan' => $row['unit']->nama,
                    'isi' => $row['isi'],
                    'jumlah' => $row['jumlah'],
                    'qty_dasar' => $row['qty_dasar'],
                    'harga' => $row['harga'],
                    'harga_beli' => (float) $row['product']->harga_beli,
                    'subtotal' => $row['subtotal'],
                ]);

                StockMovement::create([
                    'product_id' => $row['product']->id,
                    'user_id' => $request->user()->id,
                    'tipe' => 'keluar',
                    'jumlah' => -$row['jumlah'],
                    'satuan' => $row['unit']->nama,
                    'isi' => $row['isi'],
                    'qty' => -$row['qty_dasar'],
                    'stok_sebelum' => $row['sebelum'],
                    'stok_sesudah' => $row['sesudah'],
                    'harga_beli' => null,
                    'catatan' => $sale->invoice,
                ]);
            }

            foreach ($products as $pid => $product) {
                $product->update(['stok' => $stok[$pid]]);
            }

            return $sale;
        });

        return redirect()
            ->route('sales.receipt', $sale)
            ->with('status', 'Transaksi berhasil disimpan.');
    }

    public function receipt(Sale $sale)
    {
        $sale->load(['items', 'user']);

        return view('sales.receipt', compact('sale'));
    }
}