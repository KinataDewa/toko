<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // produk nonaktif hanya boleh dilihat pemilik
        $arsip = $request->boolean('arsip') && $request->user()->role === 'owner';

        $products = Product::with(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices'])
            ->where('aktif', ! $arsip)
            ->when($request->q, function ($query, $s) {
                $query->where(function ($w) use ($s) {
                    $w->where('nama', 'like', "%{$s}%")->orWhere('barcode', $s);
                });
            })
            ->orderBy('nama')
            ->paginate(20)
            ->withQueryString();

        return view('products.index', compact('products', 'arsip'));
    }

    public function create()
    {
        return view('products.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $data['units'] = $this->prepareUnits($data);

        DB::transaction(function () use ($data, $request) {
            $product = Product::create([
                'nama' => $data['nama'],
                'kategori' => $data['kategori'],
                'barcode' => $data['barcode'] ?? null,
                'satuan_dasar' => $data['satuan_dasar'],
                'boleh_desimal' => $request->boolean('boleh_desimal'),
                'stok' => 0,
                'stok_minimum' => $data['stok_minimum'] ?? 0,
                'harga_beli' => $data['harga_beli'],
            ]);

            $this->saveUnits($product, $data['units']);
        });

        return redirect()->route('products.index')->with('status', 'Produk berhasil ditambahkan.');
    }

    public function edit(Product $product)
    {
        $product->load(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices']);

        return view('products.edit', compact('product'));
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate($this->rules($product));

        // kalau sudah ada stok, satuan terkecil dikunci supaya angka stok tidak salah arti
        if ((float) $product->stok > 0) {
            $data['satuan_dasar'] = $product->satuan_dasar;
        }

        $data['units'] = $this->prepareUnits($data);

        DB::transaction(function () use ($data, $request, $product) {
            $product->update([
                'nama' => $data['nama'],
                'kategori' => $data['kategori'],
                'barcode' => $data['barcode'] ?? null,
                'satuan_dasar' => $data['satuan_dasar'],
                'boleh_desimal' => $request->boolean('boleh_desimal'),
                'stok_minimum' => $data['stok_minimum'] ?? 0,
                'harga_beli' => $data['harga_beli'],
            ]);

            // satuan & harga dibuat ulang (harga di transaksi disimpan sebagai salinan, jadi aman)
            $product->units()->delete();
            $this->saveUnits($product, $data['units']);
        });

        return redirect()->route('products.index')->with('status', 'Produk berhasil diperbarui.');
    }

    public function toggle(Product $product)
    {
        $product->update(['aktif' => ! $product->aktif]);

        return back()->with('status', $product->aktif ? 'Produk diaktifkan kembali.' : 'Produk dinonaktifkan.');
    }

    private function rules(?Product $product = null): array
    {
        return [
            'nama' => 'required|string|max:255',
            'kategori' => 'required|in:rokok,sembako',
            'barcode' => ['nullable', 'string', 'max:50', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'satuan_dasar' => 'required|string|max:20',
            'boleh_desimal' => 'boolean',
            'stok_minimum' => 'nullable|numeric|min:0',
            'harga_beli' => 'required|numeric|min:0',
            'units' => 'required|array|min:1',
            'units.*.nama' => 'required|string|max:20',
            'units.*.isi' => 'required|numeric|min:0.001',
            'units.*.prices' => 'required|array|min:1',
            'units.*.prices.*.min_qty' => 'required|numeric|min:0.001',
            'units.*.prices.*.harga' => 'required|numeric|min:0',
        ];
    }

    /** Baris pertama = satuan terkecil (isi 1). Nama satuan tidak boleh kembar. */
    private function prepareUnits(array $data): array
    {
        $units = array_values($data['units']);
        $units[0]['nama'] = $data['satuan_dasar'];
        $units[0]['isi'] = 1;

        $names = array_map(fn ($u) => mb_strtolower(trim($u['nama'])), $units);
        if (count($names) !== count(array_unique($names))) {
            throw ValidationException::withMessages([
                'units' => 'Nama satuan tidak boleh sama (termasuk dengan satuan terkecil).',
            ]);
        }

        return $units;
    }

    private function saveUnits(Product $product, array $units): void
    {
        foreach ($units as $u) {
            $unit = $product->units()->create(['nama' => trim($u['nama']), 'isi' => $u['isi']]);
            foreach ($u['prices'] as $p) {
                $unit->prices()->create(['min_qty' => $p['min_qty'], 'harga' => $p['harga']]);
            }
        }
    }
}