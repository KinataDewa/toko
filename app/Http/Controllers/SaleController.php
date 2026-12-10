<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\LotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $isOwner = $user->role === 'owner';

        $request->validate([
            'dari' => 'nullable|date',
            'sampai' => 'nullable|date',
            'metode' => 'nullable|in:tunai,qris,transfer',
            'q' => 'nullable|string|max:50',
        ]);

        // kasir hanya melihat transaksinya sendiri hari ini
        $dari = $isOwner ? ($request->input('dari') ?: today()->toDateString()) : today()->toDateString();
        $sampai = $isOwner ? ($request->input('sampai') ?: $dari) : today()->toDateString();
        if ($dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $base = Sale::query()
            ->whereDate('created_at', '>=', $dari)
            ->whereDate('created_at', '<=', $sampai)
            ->when(! $isOwner, fn ($q) => $q->where('user_id', $user->id))
            ->when($request->metode, fn ($q, $m) => $q->where('metode_bayar', $m))
            ->when($request->q, fn ($q, $s) => $q->where('invoice', 'like', '%' . trim($s) . '%'));

        $selesai = (clone $base)->where('status', 'selesai');
        $omzet = (clone $selesai)->sum('total');
        $jumlah = (clone $selesai)->count();
        $perMetode = (clone $selesai)
            ->selectRaw('metode_bayar, SUM(total) as total, COUNT(*) as jumlah')
            ->groupBy('metode_bayar')
            ->get()
            ->keyBy('metode_bayar');

        $sales = (clone $base)
            ->with('user')
            ->withCount('items')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('sales.index', compact('sales', 'omzet', 'jumlah', 'perMetode', 'isOwner', 'dari', 'sampai'));
    }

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
                        'harga_grosir' => $u->harga_grosir !== null ? (float) $u->harga_grosir : null,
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
            'items.*.grosir' => 'nullable|boolean',
        ], [
            'items.required' => 'Keranjang masih kosong.',
            'items.*.jumlah.gt' => 'Jumlah barang harus lebih dari 0.',
            'items.*.jumlah.required' => 'Jumlah barang wajib diisi.',
        ]);

        // gabungkan baris yang produk, satuan, dan jenis harganya sama
        $lines = [];
        foreach ($data['items'] as $row) {
            $grosir = (bool) (int) ($row['grosir'] ?? 0);
            $key = $row['product_id'] . '-' . $row['unit_id'] . '-' . ($grosir ? 'g' : 'n');
            if (! isset($lines[$key])) {
                $lines[$key] = [
                    'product_id' => (int) $row['product_id'],
                    'unit_id' => (int) $row['unit_id'],
                    'grosir' => $grosir,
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

                // harga grosir (kalau diminta dan satuan ini punya), selain itu harga bertingkat:
                // pakai tingkat tertinggi yang sudah terpenuhi
                $pakaiGrosir = $line['grosir'] && $unit->harga_grosir !== null;
                if ($pakaiGrosir) {
                    $harga = (float) $unit->harga_grosir;
                } else {
                    $harga = (float) $unit->prices->first()->harga;
                    foreach ($unit->prices as $p) {
                        if ($jumlah + 0.0000001 >= (float) $p->min_qty) {
                            $harga = (float) $p->harga;
                        }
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
                    'grosir' => $pakaiGrosir,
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
                // modal real: ambil dari lot paling lama dulu
                $ambil = LotService::keluar(
                    $row['product']->id,
                    $row['qty_dasar'],
                    (float) $row['product']->harga_beli
                );
                $modal = $ambil['modal'];

                $item = $sale->items()->create([
                    'product_id' => $row['product']->id,
                    'nama' => $row['product']->nama,
                    'satuan' => $row['unit']->nama,
                    'isi' => $row['isi'],
                    'jumlah' => $row['jumlah'],
                    'qty_dasar' => $row['qty_dasar'],
                    'harga' => $row['harga'],
                    'harga_beli' => $row['qty_dasar'] > 0 ? round($modal / $row['qty_dasar'], 2) : 0, // rata-rata, hanya tampilan
                    'modal' => $modal,
                    'subtotal' => $row['subtotal'],
                ]);

                // tandai baris yang dijual dengan harga grosir
                if ($row['grosir']) {
                    DB::table('sale_items')->where('id', $item->id)->update(['grosir' => true]);
                }

                foreach ($ambil['bagian'] as $b) {
                    DB::table('sale_item_lots')->insert([
                        'sale_item_id' => $item->id,
                        'stock_lot_id' => $b['stock_lot_id'],
                        'qty' => $b['qty'],
                        'harga_beli' => $b['harga_beli'],
                    ]);
                }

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

        // pesanan tersimpan yang baru saja dibayar dihapus dari daftar
        if ($request->filled('held_id')) {
            DB::table('held_orders')->where('id', (int) $request->input('held_id'))->delete();
        }

        return redirect()
            ->route('sales.receipt', $sale)
            ->with('status', 'Transaksi berhasil disimpan.');
    }

    public function receipt(Sale $sale)
    {
        $sale->load(['items', 'user']);

        return view('sales.receipt', compact('sale'));
    }

    public function cancel(Request $request, Sale $sale)
    {
        $request->validate(['catatan' => 'nullable|string|max:255']);

        DB::transaction(function () use ($request, $sale) {
            $sale = Sale::lockForUpdate()->with('items')->findOrFail($sale->id);

            if ($sale->status !== 'selesai') {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi ini sudah dibatalkan sebelumnya.',
                ]);
            }

            foreach ($sale->items as $item) {
                $product = Product::lockForUpdate()->findOrFail($item->product_id);
                $sebelum = (float) $product->stok;
                $qty = (float) $item->qty_dasar;
                $sesudah = round($sebelum + $qty, 3);

                $product->update(['stok' => $sesudah]);

                // kembalikan ke lot asalnya (transaksi lama tanpa catatan lot -> lot baru dengan harga beli tersimpan)
                $bagian = DB::table('sale_item_lots')->where('sale_item_id', $item->id)->get();
                if ($bagian->isEmpty()) {
                    $bagian = collect([(object) [
                        'stock_lot_id' => null,
                        'qty' => $qty,
                        'harga_beli' => (float) $item->harga_beli,
                    ]]);
                }
                LotService::kembalikan($product->id, $bagian);

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'tipe' => 'batal',
                    'jumlah' => $item->jumlah,
                    'satuan' => $item->satuan,
                    'isi' => $item->isi,
                    'qty' => $qty,
                    'stok_sebelum' => $sebelum,
                    'stok_sesudah' => $sesudah,
                    'harga_beli' => null,
                    'catatan' => 'Batal ' . $sale->invoice,
                ]);
            }

            $sale->update([
                'status' => 'batal',
                'catatan' => $request->input('catatan') ?: null,
            ]);
        });

        return back()->with('status', 'Transaksi dibatalkan dan stok dikembalikan.');
    }
}