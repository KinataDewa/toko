<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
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

        return view('stock.index', compact('products', 'movements'));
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
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_id.required' => 'Pilih produk di setiap baris.',
            'items.*.unit_id.required' => 'Pilih satuan di setiap baris.',
            'items.*.jumlah.required' => 'Isi jumlah di setiap baris.',
            'items.*.jumlah.gt' => 'Jumlah harus lebih dari 0.',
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

                $update = ['stok' => $sesudah];
                if ($hargaBeli !== null) {
                    // harga beli produk disimpan per satuan terkecil
                    $update['harga_beli'] = round($hargaBeli / $isi, 2);
                }
                $product->update($update);

                StockMovement::create([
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

                StockMovement::create([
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

                $berubah++;
            }
        });

        $pesan = $berubah > 0
            ? "Koreksi stok disimpan untuk {$berubah} produk."
            : 'Tidak ada perubahan stok.';

        return redirect()->route('stock.opname')->with('status', $pesan);
    }

    private function productsForForm()
    {
        return Product::where('aktif', true)
            ->with(['units' => fn ($q) => $q->orderBy('isi')])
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
                ])->values(),
            ])
            ->values();
    }
}