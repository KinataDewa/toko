<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\LotService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $isOwner = $user->isOwnerOrAbove();
        $isSuperAdmin = $user->isSuperAdmin();

        $request->validate([
            'dari' => 'nullable|date',
            'sampai' => 'nullable|date',
            'metode' => 'nullable|in:tunai,qris,transfer,kasbon',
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
            ->with(['user', 'customer'])
            ->withCount('items')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('sales.index', compact('sales', 'omzet', 'jumlah', 'perMetode', 'isOwner', 'isSuperAdmin', 'dari', 'sampai'));
    }

    public function create()
    {
        $products = Product::where('aktif', true)
            ->with(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices', 'units.grosirPrices'])
            ->orderBy('nama')
            ->get()
            ->map(function ($p) {
                $units = $p->units->filter(fn ($u) => $u->prices->isNotEmpty());

                return [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'kategori' => $p->kategori,
                    'barcode' => $p->barcode,
                    'gambar' => $p->gambar ? '/storage/' . $p->gambar : null,                    
                    'satuan_dasar' => $p->satuan_dasar,
                    'boleh_desimal' => (bool) $p->boleh_desimal,
                    'stok' => (float) $p->stok,
                    'units' => $units->map(fn ($u) => [
                        'id' => $u->id,
                        'nama' => $u->nama,
                        'isi' => (float) $u->isi,
                        'harga_grosir' => $u->grosirPrices->isNotEmpty() ? (float) $u->grosirPrices->first()->harga : null,
                        'grosir' => $u->grosirPrices->map(fn ($g) => [
                            'min_qty' => (float) $g->min_qty,
                            'harga' => (float) $g->harga,
                        ])->values(),                        
                        'prices' => $u->prices->map(fn ($pr) => [
                            'min_qty' => (float) $pr->min_qty,
                            'harga' => (float) $pr->harga,
                        ])->values(),
                    ])->values(),
                ];
            })
            ->filter(fn ($p) => $p['units']->isNotEmpty())
            ->values();

        // pelanggan aktif beserta sisa utangnya (untuk pilihan kasbon)
        $customers = Customer::where('aktif', true)
            ->withSum(['sales as utang' => fn ($s) => $s->where('status', 'selesai')], 'piutang')
            ->orderBy('nama')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'nama' => $c->nama,
                'telepon' => $c->telepon,
                'limit' => $c->limit_kasbon !== null ? (float) $c->limit_kasbon : null,
                'utang' => (float) ($c->utang ?? 0),
            ])
            ->values();

        return view('sales.create', compact('products', 'customers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'metode_bayar' => 'required|in:tunai,qris,transfer,kasbon',
            'bayar' => 'nullable|numeric|min:0',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'customer_nama' => 'nullable|string|max:100',
            'customer_telp' => 'nullable|string|max:30',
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

        if ($data['metode_bayar'] === 'kasbon'
            && empty($data['customer_id'])
            && trim((string) ($data['customer_nama'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'customer_id' => 'Pilih atau isi nama pelanggan untuk kasbon.',
            ]);
        }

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

                $unit = ProductUnit::with(['prices', 'grosirPrices'])->where('product_id', $pid)->find($line['unit_id']);                if (! $unit || $unit->prices->isEmpty()) {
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
                $pakaiGrosir = $line['grosir'] && $unit->grosirPrices->isNotEmpty();
                if ($pakaiGrosir) {
                    $harga = (float) $unit->grosirPrices->first()->harga;
                    foreach ($unit->grosirPrices as $g) {
                        if ($jumlah + 0.0000001 >= (float) $g->min_qty) {
                            $harga = (float) $g->harga;
                        }
                    }                } else {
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
            $kembalian = 0.0;
            $piutang = 0.0;
            $customerId = null;

            if ($data['metode_bayar'] === 'tunai') {
                if ($bayar + 0.0001 < $total) {
                    throw ValidationException::withMessages([
                        'bayar' => 'Uang bayar kurang dari total belanja.',
                    ]);
                }
                $kembalian = $bayar - $total;
            } elseif ($data['metode_bayar'] === 'kasbon') {
                // bayar = uang muka (boleh 0), sisanya jadi utang
                if ($bayar >= $total - 0.0001) {
                    throw ValidationException::withMessages([
                        'bayar' => 'Uang muka harus kurang dari total belanja. Kalau dibayar lunas, pilih metode bayar biasa.',
                    ]);
                }
                $piutang = round($total - $bayar, 2);

                if (! empty($data['customer_id'])) {
                    $customer = Customer::where('aktif', true)->find($data['customer_id']);
                    if (! $customer) {
                        throw ValidationException::withMessages([
                            'customer_id' => 'Pelanggan tidak ditemukan atau sudah dinonaktifkan.',
                        ]);
                    }
                } else {
                    // pelanggan baru dari kasir: otomatis masuk daftar pelanggan
                    $nama = trim((string) $data['customer_nama']);
                    $telp = trim((string) ($data['customer_telp'] ?? ''));

                    $customer = Customer::whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
                        ->when(
                            $telp !== '',
                            fn ($q) => $q->where('telepon', $telp),
                            fn ($q) => $q->where(fn ($w) => $w->whereNull('telepon')->orWhere('telepon', ''))
                        )
                        ->first()
                        ?? Customer::create([
                            'nama' => $nama,
                            'telepon' => $telp !== '' ? $telp : null,
                            'aktif' => true,
                        ]);
                }
                $customerId = $customer->id;
            } else {
                $bayar = $total;
            }

            $sale = Sale::create([
                'invoice' => 'TMP-' . Str::random(16),
                'user_id' => $request->user()->id,
                'customer_id' => $customerId,
                'metode_bayar' => $data['metode_bayar'],
                'total' => $total,
                'bayar' => $bayar,
                'kembalian' => $kembalian,
                'piutang' => $piutang,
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
        $sale->load(['items', 'user', 'customer']);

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

            // kasbon yang sudah menerima cicilan tidak bisa langsung dibatalkan
            if ($sale->metode_bayar === 'kasbon') {
                $adaCicilan = DB::table('debt_payment_sales')
                    ->join('debt_payments', 'debt_payments.id', '=', 'debt_payment_sales.debt_payment_id')
                    ->where('debt_payment_sales.sale_id', $sale->id)
                    ->where('debt_payments.status', 'selesai')
                    ->exists();

                if ($adaCicilan) {
                    throw ValidationException::withMessages([
                        'sale' => 'Transaksi kasbon ini sudah menerima cicilan. Batalkan pembayaran cicilannya dulu di halaman pelanggan.',
                    ]);
                }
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
                'piutang' => 0,
                'catatan' => $request->input('catatan') ?: null,
            ]);
        });

        return back()->with('status', 'Transaksi dibatalkan dan stok dikembalikan.');
    }

    public function edit(Sale $sale)
    {
        $sale->load(['items', 'user', 'customer']);

        $usedProductIds = $sale->items->pluck('product_id')->unique()->all();

        $products = Product::where('aktif', true)
            ->orWhereIn('id', $usedProductIds)
            ->with(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices', 'units.grosirPrices'])
            ->orderBy('nama')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'satuan_dasar' => $p->satuan_dasar,
                'boleh_desimal' => (bool) $p->boleh_desimal,
                'aktif' => (bool) $p->aktif,
                'units' => $p->units->map(fn ($u) => [
                    'nama' => $u->nama,
                    'isi' => (float) $u->isi,
                    'harga' => $u->prices->isNotEmpty() ? (float) $u->prices->first()->harga : 0.0,
                    'harga_grosir' => $u->grosirPrices->isNotEmpty() ? (float) $u->grosirPrices->first()->harga : null,
                ])->values(),
            ])
            ->values();

        $customers = Customer::where('aktif', true)
            ->when($sale->customer_id, fn ($q, $cid) => $q->orWhere('id', $cid))
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'telepon']);

        $hasActiveInstallments = $this->hasActiveInstallments($sale);

        return view('sales.edit', compact('sale', 'products', 'customers', 'hasActiveInstallments'));
    }

    public function update(Request $request, Sale $sale)
    {
        $data = $request->validate([
            'created_at' => 'required|date',
            'metode_bayar' => 'required|in:tunai,qris,transfer,kasbon',
            'bayar' => 'nullable|numeric|min:0',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'catatan' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.satuan' => 'required|string|max:20',
            'items.*.isi' => 'required|numeric|min:0.001',
            'items.*.jumlah' => 'required|numeric|gt:0',
            'items.*.harga' => 'required|numeric|min:0',
            'items.*.grosir' => 'nullable|boolean',
        ], [
            'created_at.required' => 'Tanggal transaksi wajib diisi.',
            'items.required' => 'Transaksi harus memiliki minimal satu barang.',
            'items.*.jumlah.gt' => 'Jumlah barang harus lebih dari 0.',
            'items.*.harga.min' => 'Harga tidak boleh negatif.',
        ]);

        if ($data['metode_bayar'] === 'kasbon' && empty($data['customer_id'])) {
            throw ValidationException::withMessages([
                'customer_id' => 'Pilih pelanggan untuk transaksi kasbon.',
            ]);
        }

        $waktu = Carbon::parse($data['created_at']);

        DB::transaction(function () use ($data, $sale, $waktu, $request) {
            $sale = Sale::lockForUpdate()->with('items')->findOrFail($sale->id);

            if ($this->hasActiveInstallments($sale)) {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi kasbon ini sudah menerima cicilan. Batalkan pembayaran cicilannya dulu di halaman pelanggan sebelum mengedit transaksi.',
                ]);
            }

            $isSelesai = $sale->status === 'selesai';

            // 1. Jika transaksi masih selesai, kembalikan stok & lot FIFO lama terlebih dahulu
            if ($isSelesai) {
                foreach ($sale->items as $oldItem) {
                    $oldProduct = Product::lockForUpdate()->find($oldItem->product_id);
                    if (! $oldProduct) {
                        continue;
                    }

                    $oldQty = (float) $oldItem->qty_dasar;
                    $oldProduct->update(['stok' => round((float) $oldProduct->stok + $oldQty, 3)]);

                    $bagian = DB::table('sale_item_lots')->where('sale_item_id', $oldItem->id)->get();
                    if ($bagian->isEmpty()) {
                        $bagian = collect([(object) [
                            'stock_lot_id' => null,
                            'qty' => $oldQty,
                            'harga_beli' => (float) $oldItem->harga_beli,
                        ]]);
                    }
                    LotService::kembalikan($oldProduct->id, $bagian);
                }

                StockMovement::where('tipe', 'keluar')
                    ->where('catatan', $sale->invoice)
                    ->delete();
            }

            // 2. Siapkan item baru & validasi aturan produk
            $products = [];
            $stok = [];
            $prepared = [];
            $total = 0.0;

            foreach ($data['items'] as $i => $row) {
                $pid = (int) $row['product_id'];
                if (! isset($products[$pid])) {
                    $product = Product::lockForUpdate()->findOrFail($pid);
                    $products[$pid] = $product;
                    $stok[$pid] = (float) $product->stok;
                }
                $product = $products[$pid];

                $jumlah = round((float) $row['jumlah'], 3);
                $isi = round((float) $row['isi'], 3);
                $qtyDasar = round($jumlah * $isi, 3);
                $harga = round((float) $row['harga'], 2);

                if (! $product->boleh_desimal && abs($qtyDasar - round($qtyDasar)) > 0.0001) {
                    throw ValidationException::withMessages([
                        "items.$i.jumlah" => "{$product->nama}: jumlah harus bilangan bulat (produk ini tidak boleh desimal).",
                    ]);
                }

                $subtotal = (float) round($harga * $jumlah);
                $sebelum = $stok[$pid];
                $sesudah = $isSelesai ? round($sebelum - $qtyDasar, 3) : $sebelum;
                if ($isSelesai) {
                    $stok[$pid] = $sesudah;
                }
                $total += $subtotal;

                $prepared[] = [
                    'product' => $product,
                    'satuan' => trim($row['satuan']),
                    'isi' => $isi,
                    'jumlah' => $jumlah,
                    'qty_dasar' => $qtyDasar,
                    'harga' => $harga,
                    'grosir' => (bool) (int) ($row['grosir'] ?? 0),
                    'subtotal' => $subtotal,
                    'sebelum' => $sebelum,
                    'sesudah' => $sesudah,
                ];
            }

            // 3. Hitung pembayaran
            $bayar = isset($data['bayar']) ? (float) $data['bayar'] : 0.0;
            $kembalian = 0.0;
            $piutang = 0.0;
            $customerId = null;

            if ($data['metode_bayar'] === 'tunai') {
                if ($bayar + 0.0001 < $total) {
                    throw ValidationException::withMessages([
                        'bayar' => 'Uang bayar kurang dari total belanja.',
                    ]);
                }
                $kembalian = round($bayar - $total, 2);
            } elseif ($data['metode_bayar'] === 'kasbon') {
                if ($bayar >= $total - 0.0001) {
                    throw ValidationException::withMessages([
                        'bayar' => 'Uang muka harus kurang dari total belanja. Kalau dibayar lunas, pilih metode bayar biasa.',
                    ]);
                }
                $customerId = (int) $data['customer_id'];
                $piutang = $isSelesai ? round($total - $bayar, 2) : 0.0;
            } else {
                $bayar = $total;
            }

            // 4. Hapus item lama & simpan item baru
            $sale->items()->delete();

            foreach ($prepared as $row) {
                if ($isSelesai) {
                    $ambil = LotService::keluar(
                        $row['product']->id,
                        $row['qty_dasar'],
                        (float) $row['product']->harga_beli
                    );
                    $modal = $ambil['modal'];
                    $bagian = $ambil['bagian'];
                } else {
                    $modal = round($row['qty_dasar'] * (float) $row['product']->harga_beli, 4);
                    $bagian = [];
                }

                $item = $sale->items()->create([
                    'product_id' => $row['product']->id,
                    'nama' => $row['product']->nama,
                    'satuan' => $row['satuan'],
                    'isi' => $row['isi'],
                    'jumlah' => $row['jumlah'],
                    'qty_dasar' => $row['qty_dasar'],
                    'harga' => $row['harga'],
                    'grosir' => $row['grosir'],
                    'harga_beli' => $row['qty_dasar'] > 0 ? round($modal / $row['qty_dasar'], 2) : 0,
                    'modal' => $modal,
                    'subtotal' => $row['subtotal'],
                ]);

                foreach ($bagian as $b) {
                    DB::table('sale_item_lots')->insert([
                        'sale_item_id' => $item->id,
                        'stock_lot_id' => $b['stock_lot_id'],
                        'qty' => $b['qty'],
                        'harga_beli' => $b['harga_beli'],
                    ]);
                }

                if ($isSelesai) {
                    $movement = new StockMovement([
                        'product_id' => $row['product']->id,
                        'user_id' => $sale->user_id ?? $request->user()->id,
                        'tipe' => 'keluar',
                        'jumlah' => -$row['jumlah'],
                        'satuan' => $row['satuan'],
                        'isi' => $row['isi'],
                        'qty' => -$row['qty_dasar'],
                        'stok_sebelum' => $row['sebelum'],
                        'stok_sesudah' => $row['sesudah'],
                        'harga_beli' => null,
                        'catatan' => $sale->invoice,
                    ]);
                    $movement->created_at = $waktu;
                    $movement->save();
                }
            }

            if ($isSelesai) {
                foreach ($products as $pid => $product) {
                    $product->update(['stok' => $stok[$pid]]);
                }
            }

            $sale->forceFill([
                'customer_id' => $customerId,
                'metode_bayar' => $data['metode_bayar'],
                'total' => $total,
                'bayar' => $bayar,
                'kembalian' => $kembalian,
                'piutang' => $piutang,
                'catatan' => $data['catatan'] !== null && trim($data['catatan']) !== '' ? trim($data['catatan']) : null,
                'created_at' => $waktu,
            ])->save();
        });

        return redirect()
            ->route('sales.index', [
                'dari' => $waktu->toDateString(),
                'sampai' => $waktu->toDateString(),
            ])
            ->with('status', "Transaksi {$sale->invoice} berhasil diperbarui.");
    }

    public function destroy(Sale $sale)
    {
        $invoice = $sale->invoice;

        DB::transaction(function () use ($sale, &$invoice) {
            $sale = Sale::lockForUpdate()->with('items')->findOrFail($sale->id);
            $invoice = $sale->invoice;

            // kasbon yang masih punya cicilan aktif tidak boleh langsung dihapus permanen
            if ($this->hasActiveInstallments($sale)) {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi kasbon ini sudah menerima cicilan. Batalkan pembayaran cicilannya dulu di halaman pelanggan sebelum menghapus permanen.',
                ]);
            }

            // jika transaksi masih selesai (belum dibatalkan), kembalikan stok & lot FIFO terlebih dahulu
            if ($sale->status === 'selesai') {
                foreach ($sale->items as $item) {
                    $product = Product::lockForUpdate()->find($item->product_id);
                    if (! $product) {
                        continue;
                    }

                    $qty = (float) $item->qty_dasar;
                    $product->update(['stok' => round((float) $product->stok + $qty, 3)]);

                    $bagian = DB::table('sale_item_lots')->where('sale_item_id', $item->id)->get();
                    if ($bagian->isEmpty()) {
                        $bagian = collect([(object) [
                            'stock_lot_id' => null,
                            'qty' => $qty,
                            'harga_beli' => (float) $item->harga_beli,
                        ]]);
                    }
                    LotService::kembalikan($product->id, $bagian);
                }
            }

            // bersihkan log pergerakan stok terkait invoice ini
            StockMovement::whereIn('tipe', ['keluar', 'batal'])
                ->whereIn('catatan', [$sale->invoice, 'Batal ' . $sale->invoice])
                ->delete();

            // hard delete transaksi (cascade menghapus sale_items, sale_item_lots, debt_payment_sales)
            $sale->delete();
        });

        return back()->with('status', "Transaksi {$invoice} berhasil dihapus permanen.");
    }

    private function hasActiveInstallments(Sale $sale): bool
    {
        if ($sale->metode_bayar !== 'kasbon') {
            return false;
        }

        return DB::table('debt_payment_sales')
            ->join('debt_payments', 'debt_payments.id', '=', 'debt_payment_sales.debt_payment_id')
            ->where('debt_payment_sales.sale_id', $sale->id)
            ->where('debt_payments.status', 'selesai')
            ->exists();
    }
}