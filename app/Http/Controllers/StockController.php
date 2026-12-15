<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Services\LotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockController extends Controller
{
    public function index()
    {
        $products = $this->productsForForm();

        $movements = StockMovement::with(['product', 'user'])
            ->latest()
            ->limit(30)
            ->get();

        $lots = StockLot::with('product')
            ->where('qty_sisa', '>', 0)
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        $nilaiStok = $lots->sum(fn ($l) => (float) $l->qty_sisa * (float) $l->harga_beli);

        return view('stock.index', compact('products', 'movements', 'lots', 'nilaiStok'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'catatan' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.unit_id' => 'required|exists:product_units,id',
            'items.*.jumlah' => 'required|numeric|gt:0',
            'items.*.harga_beli' => 'nullable|numeric|min:0',
            'items.*.prices' => 'nullable|array',
            'items.*.prices.*' => 'array',
            'items.*.prices.*.*.min_qty' => 'required|numeric|min:0.001',
            'items.*.prices.*.*.harga' => 'required|numeric|min:0',
            'items.*.grosir' => 'nullable|array',
            'items.*.grosir.*' => 'nullable|array',
            'items.*.grosir.*.*.min_qty' => 'required|numeric|min:0.001',
            'items.*.grosir.*.*.harga' => 'nullable|numeric|min:0',
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_id.required' => 'Pilih produk di setiap baris.',
            'items.*.unit_id.required' => 'Pilih satuan di setiap baris.',
            'items.*.jumlah.required' => 'Isi jumlah di setiap baris.',
            'items.*.jumlah.gt' => 'Jumlah harus lebih dari 0.',
            'items.*.prices.*.*.harga.required' => 'Harga jual tidak boleh kosong.',
            'items.*.prices.*.*.harga.numeric' => 'Harga jual harus berupa angka.',
            'items.*.grosir.*.*.harga.numeric' => 'Harga grosir harus berupa angka.',
        ]);

        DB::transaction(function () use ($data, $request) {
            foreach (array_values($data['items']) as $i => $row) {
                $product = Product::lockForUpdate()->findOrFail($row['product_id']);
                $unit = ProductUnit::where('product_id', $product->id)->findOrFail($row['unit_id']);

                $isi = (float) $unit->isi;
                $jumlah = (float) $row['jumlah'];
                $qty = round($jumlah * $isi, 3);

                if (! $product->boleh_desimal && abs($qty - round($qty)) > 0.0001) {
                    throw ValidationException::withMessages([
                        "items.$i.jumlah" => "{$product->nama}: jumlah harus bilangan bulat (produk ini tidak boleh desimal).",
                    ]);
                }

                $sebelum = (float) $product->stok;
                $sesudah = round($sebelum + $qty, 3);

                $hargaBeli = isset($row['harga_beli']) && $row['harga_beli'] !== ''
                    ? (float) $row['harga_beli']
                    : null;

                // modal lot ini per satuan terkecil (kosong = pakai harga beli produk)
                $perDasar = $hargaBeli !== null ? $hargaBeli / $isi : (float) $product->harga_beli;

                // harga jual dan harga grosir baru berlaku untuk semua stok mulai transaksi berikutnya
                if (! empty($row['prices'])) {
                    $this->applyPrices($product, $row['prices'], $i);
                }
                if (array_key_exists('grosir', $row) && is_array($row['grosir'])) {
                    $this->applyGrosir($product, $row['grosir'], $i);
                }
                $this->checkCost($product, $perDasar, $i);

                $update = ['stok' => $sesudah];
                if ($hargaBeli !== null) {
                    // acuan harga beli produk (per satuan terkecil)
                    $update['harga_beli'] = round($perDasar, 2);
                }
                $product->update($update);

                $movement = StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'tipe' => 'masuk',
                    'jumlah' => $jumlah,
                    'satuan' => $unit->nama,
                    'isi' => $isi,
                    'qty' => $qty,
                    'stok_sebelum' => $sebelum,
                    'stok_sesudah' => $sesudah,
                    'harga_beli' => $hargaBeli,
                    'catatan' => $data['catatan'] ?? null,
                ]);

                LotService::masuk($product->id, $qty, $perDasar, $sesudah, $movement->id);
            }
        });

        return redirect()->route('stock.index')->with('status', 'Stok masuk berhasil dicatat.');
    }

    public function opname()
    {
        $products = $this->productsForForm();

        $koreksi = StockMovement::with(['product', 'user'])
            ->where('tipe', 'koreksi')
            ->latest()
            ->limit(10)
            ->get();

        return view('stock.opname', compact('products', 'koreksi'));
    }

    public function adjust(Request $request)
    {
        $data = $request->validate([
            'mode' => 'required|in:sisa,kurangi',
            'alasan' => 'required|string|max:200',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.counts' => 'required|array',
            'items.*.counts.*' => 'nullable|numeric|min:0',
        ], [
            'alasan.required' => 'Isi alasan koreksi.',
            'items.required' => 'Tambahkan minimal satu produk.',
            'items.*.product_id.required' => 'Pilih produk di setiap baris.',
            'items.*.counts.required' => 'Isi jumlah di setiap baris.',
            'items.*.counts.*.min' => 'Jumlah tidak boleh negatif.',
        ]);

        $ids = array_map(fn ($r) => (int) $r['product_id'], $data['items']);
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'items' => 'Satu produk hanya boleh muncul sekali. Isi semua satuannya di baris yang sama.',
            ]);
        }

        $kurangi = $data['mode'] === 'kurangi';
        $berubah = 0;

        DB::transaction(function () use ($data, $request, $kurangi, &$berubah) {
            $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');

            foreach ($data['items'] as $row) {
                $product = Product::lockForUpdate()->findOrFail($row['product_id']);
                $units = ProductUnit::where('product_id', $product->id)->get()->keyBy('id');

                // jumlah yang diisi = semua satuan dijumlahkan, dikonversi ke satuan terkecil
                $input = 0.0;
                $terisi = false;
                foreach ($row['counts'] as $uid => $val) {
                    if ($val === null || $val === '') {
                        continue;
                    }
                    $unit = $units[(int) $uid] ?? null;
                    if (! $unit) {
                        throw ValidationException::withMessages([
                            'items' => "Satuan tidak dikenal untuk {$product->nama}.",
                        ]);
                    }
                    $terisi = true;
                    $input += (float) $val * (float) $unit->isi;
                }

                if (! $terisi) {
                    throw ValidationException::withMessages([
                        'items' => $kurangi
                            ? "Isi jumlah yang dikurangi untuk {$product->nama}."
                            : "Isi hasil hitung untuk {$product->nama} (isi 0 kalau memang habis).",
                    ]);
                }

                $input = round($input, 3);
                $sebelum = (float) $product->stok;

                if ($kurangi) {
                    $target = round($sebelum - $input, 3);
                    if ($target < -0.0005) {
                        throw ValidationException::withMessages([
                            'items' => "{$product->nama}: pengurangan ({$fmt($input)} {$product->satuan_dasar}) lebih besar dari stok sistem "
                                . "({$fmt($sebelum)} {$product->satuan_dasar}). Kalau stok sistem memang salah, pakai mode Input sisa stok.",
                        ]);
                    }
                } else {
                    $target = $input;
                }

                if (! $product->boleh_desimal && abs($target - round($target)) > 0.0001) {
                    throw ValidationException::withMessages([
                        'items' => "{$product->nama}: jumlah harus bilangan bulat (produk ini tidak boleh desimal).",
                    ]);
                }

                $selisih = round($target - $sebelum, 3);

                if (abs($selisih) < 0.0005) {
                    continue; // tidak ada perubahan
                }

                $product->update(['stok' => $target]);

                $movement = StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'tipe' => 'koreksi',
                    'jumlah' => $selisih,
                    'satuan' => $product->satuan_dasar,
                    'isi' => 1,
                    'qty' => $selisih,
                    'stok_sebelum' => $sebelum,
                    'stok_sesudah' => $target,
                    'harga_beli' => null,
                    'catatan' => $data['alasan'],
                ]);

                // kurang: ambil dari lot paling lama; lebih: lot baru dengan harga beli acuan produk
                if ($selisih < 0) {
                    LotService::keluar($product->id, abs($selisih), (float) $product->harga_beli);
                } else {
                    LotService::masuk($product->id, $selisih, (float) $product->harga_beli, $target, $movement->id);
                }

                $berubah++;
            }
        });

        $pesan = $berubah > 0
            ? "Koreksi stok disimpan untuk {$berubah} produk."
            : 'Tidak ada perubahan stok.';

        return redirect()->route('stock.opname')->with('status', $pesan);
    }

    public function destroyMovement(StockMovement $movement)
    {
        DB::transaction(function () use ($movement) {
            $movement = StockMovement::lockForUpdate()->findOrFail($movement->id);
            StockLot::where('stock_movement_id', $movement->id)->update(['stock_movement_id' => null]);
            $movement->delete();
        });

        return back()->with('status', 'Catatan stok berhasil dihapus permanen.');
    }

    /** Ganti tingkat harga satuan yang berubah saja (id satuan tetap). */
    private function applyPrices(Product $product, array $prices, int $i): void
    {
        $units = ProductUnit::with('prices')->where('product_id', $product->id)->get()->keyBy('id');

        foreach ($prices as $uid => $tiers) {
            $unit = $units[(int) $uid] ?? null;
            if (! $unit) {
                throw ValidationException::withMessages([
                    "items.$i.harga_beli" => "Satuan tidak dikenal untuk {$product->nama}.",
                ]);
            }

            $baru = collect($tiers)
                ->map(fn ($t) => ['min_qty' => round((float) $t['min_qty'], 3), 'harga' => (float) $t['harga']])
                ->sortBy('min_qty')
                ->values()
                ->all();

            $lama = $unit->prices
                ->map(fn ($p) => ['min_qty' => round((float) $p->min_qty, 3), 'harga' => (float) $p->harga])
                ->values()
                ->all();

            if ($baru == $lama) {
                continue; // tidak ada perubahan harga
            }

            $unit->prices()->delete();
            foreach ($baru as $t) {
                $unit->prices()->create($t);
            }
        }
    }

    /** Ganti tingkat harga grosir satuan yang berubah saja. Harga kosong = tingkat itu dihapus. */
    private function applyGrosir(Product $product, array $grosir, int $i): void
    {
        $units = ProductUnit::with('grosirPrices')->where('product_id', $product->id)->get()->keyBy('id');

        foreach ($grosir as $uid => $tiers) {
            $unit = $units[(int) $uid] ?? null;
            if (! $unit) {
                throw ValidationException::withMessages([
                    "items.$i.harga_beli" => "Satuan tidak dikenal untuk {$product->nama}.",
                ]);
            }

            $baru = collect($tiers)
                ->filter(fn ($t) => isset($t['harga']) && $t['harga'] !== '')
                ->map(fn ($t) => ['min_qty' => round((float) $t['min_qty'], 3), 'harga' => round((float) $t['harga'], 2)])
                ->sortBy('min_qty')
                ->values()
                ->all();

            if (count($baru) !== count(array_unique(array_column($baru, 'min_qty')))) {
                throw ValidationException::withMessages([
                    "items.$i.harga_beli" => "{$product->nama}: ada dua tingkat harga grosir {$unit->nama} dengan jumlah mulai yang sama.",
                ]);
            }

            $lama = $unit->grosirPrices
                ->map(fn ($g) => ['min_qty' => round((float) $g->min_qty, 3), 'harga' => round((float) $g->harga, 2)])
                ->values()
                ->all();

            if ($baru == $lama) {
                continue; // tidak ada perubahan harga grosir
            }

            $unit->grosirPrices()->delete();
            foreach ($baru as $t) {
                $unit->grosirPrices()->create($t);
            }
            $unit->update(['harga_grosir' => $baru ? $baru[0]['harga'] : null]);
        }
    }

    /** Harga jual termurah dan harga grosir tiap satuan tidak boleh di bawah modal lot baru. */
    private function checkCost(Product $product, float $perDasar, int $i): void
    {
        if ($perDasar <= 0) {
            return;
        }

        $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
        $units = ProductUnit::with(['prices', 'grosirPrices'])->where('product_id', $product->id)->get();

        foreach ($units as $u) {
            $modal = $perDasar * (float) $u->isi;

            if ($u->prices->isNotEmpty()) {
                $termurah = (float) $u->prices->min('harga');

                if ($termurah + 0.0001 < $modal) {
                    throw ValidationException::withMessages([
                        "items.$i.harga_beli" => "{$product->nama}: harga jual {$u->nama} ({$rp($termurah)}) lebih rendah dari modalnya ({$rp($modal)}). "
                            . 'Naikkan harga jualnya di bagian Harga jual, atau cek harga beli yang diisi.',
                    ]);
                }
            }

            if ($u->grosirPrices->isNotEmpty()) {
                $termurahGrosir = (float) $u->grosirPrices->min('harga');

                if ($termurahGrosir + 0.0001 < $modal) {
                    throw ValidationException::withMessages([
                        "items.$i.harga_beli" => "{$product->nama}: harga grosir {$u->nama} ({$rp($termurahGrosir)}) lebih rendah dari modalnya ({$rp($modal)}). "
                            . 'Naikkan harga grosirnya, atau cek harga beli yang diisi.',
                    ]);
                }
            }
        }
    }

    private function productsForForm()
    {
        return Product::where('aktif', true)
            ->with(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices', 'units.grosirPrices'])
            ->orderBy('nama')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'satuan_dasar' => $p->satuan_dasar,
                'boleh_desimal' => (bool) $p->boleh_desimal,
                'stok' => (float) $p->stok,
                'harga_beli' => (float) $p->harga_beli,
                'units' => $p->units->map(fn ($u) => [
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
            ])
            ->values();
    }
}