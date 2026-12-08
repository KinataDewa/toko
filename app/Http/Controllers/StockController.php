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
        $products = Product::where('aktif', true)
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
}