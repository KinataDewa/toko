<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // produk nonaktif hanya boleh dilihat pemilik / super admin
        $arsip = $request->boolean('arsip') && $request->user()->isOwnerOrAbove();

        $products = Product::with(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices', 'units.grosirPrices'])
            ->withCount(['saleItems', 'stockMovements', 'stockLots'])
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
        $data = $request->validate($this->rules(), $this->messages());
        $data['units'] = $this->prepareUnits($data);
        $this->checkPrices($data);

        $gambar = $request->hasFile('gambar') ? ImageService::simpan($request->file('gambar'), 'produk') : null;

        try {
            DB::transaction(function () use ($data, $request, $gambar) {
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

                if ($gambar) {
                    $product->gambar = $gambar;
                    $product->save();
                }

                $this->saveUnits($product, $data['units']);
            });
        } catch (\Throwable $e) {
            ImageService::hapus($gambar);
            throw $e;
        }

        return redirect()->route('products.index')->with('status', 'Produk berhasil ditambahkan.');
    }

    public function edit(Product $product)
    {
        $product->load(['units' => fn ($q) => $q->orderBy('isi'), 'units.prices', 'units.grosirPrices']);

        return view('products.edit', compact('product'));
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate($this->rules($product), $this->messages());

        // kalau sudah ada stok, satuan terkecil dikunci supaya angka stok tidak salah arti
        if ((float) $product->stok > 0) {
            $data['satuan_dasar'] = $product->satuan_dasar;
        }

        $data['units'] = $this->prepareUnits($data);
        $this->checkPrices($data);

        $lama = $product->gambar;
        $baru = $request->hasFile('gambar') ? ImageService::simpan($request->file('gambar'), 'produk') : null;
        $hapus = $request->boolean('hapus_gambar');

        try {
            DB::transaction(function () use ($data, $request, $product, $baru, $hapus) {
                $product->update([
                    'nama' => $data['nama'],
                    'kategori' => $data['kategori'],
                    'barcode' => $data['barcode'] ?? null,
                    'satuan_dasar' => $data['satuan_dasar'],
                    'boleh_desimal' => $request->boolean('boleh_desimal'),
                    'stok_minimum' => $data['stok_minimum'] ?? 0,
                    'harga_beli' => $data['harga_beli'],
                ]);

                if ($baru) {
                    $product->gambar = $baru;
                    $product->save();
                } elseif ($hapus) {
                    $product->gambar = null;
                    $product->save();
                }

                // satuan & harga dibuat ulang (harga di transaksi disimpan sebagai salinan, jadi aman)
                $product->units()->delete();
                $this->saveUnits($product, $data['units']);
            });
        } catch (\Throwable $e) {
            ImageService::hapus($baru);
            throw $e;
        }

        if ($baru || $hapus) {
            ImageService::hapus($lama);
        }

        return redirect()->route('products.index')->with('status', 'Produk berhasil diperbarui.');
    }

    public function toggle(Product $product)
    {
        $product->update(['aktif' => ! $product->aktif]);

        return back()->with('status', $product->aktif ? 'Produk diaktifkan kembali.' : 'Produk dinonaktifkan.');
    }

    public function destroy(Request $request, Product $product)
    {
        $hasSales = $product->saleItems()->exists();
        $hasStockHistory = $product->stockMovements()->exists() || $product->stockLots()->exists();

        if ($hasSales) {
            return back()->with(
                'error',
                $request->user()->isSuperAdmin()
                    ? 'Produk ini masih tercatat di riwayat transaksi. Hapus transaksinya dulu di Riwayat sebelum menghapus produk.'
                    : 'Produk ini sudah punya riwayat transaksi, jadi tidak bisa dihapus. Nonaktifkan saja.'
            );
        }

        if ($hasStockHistory && ! $request->user()->isSuperAdmin()) {
            return back()->with('error', 'Produk ini sudah punya riwayat stok, jadi tidak bisa dihapus. Nonaktifkan saja.');
        }

        $nama = $product->nama;
        $gambar = $product->gambar;

        DB::transaction(function () use ($product, $hasStockHistory) {
            if ($hasStockHistory) {
                $product->stockLots()->delete();
                $product->stockMovements()->delete();
            }

            $product->delete();
        });

        ImageService::hapus($gambar);

        return back()->with('status', "Produk {$nama} berhasil dihapus.");
    }

    private function rules(?Product $product = null): array
    {
        return [
            'nama' => 'required|string|max:255',
            'kategori' => 'required|in:rokok,sembako',
            'barcode' => ['nullable', 'string', 'max:50', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'gambar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'satuan_dasar' => 'required|string|max:20',
            'boleh_desimal' => 'boolean',
            'stok_minimum' => 'nullable|numeric|min:0',
            'harga_beli' => 'required|numeric|min:0',
            'units' => 'required|array|min:1',
            'units.*.nama' => 'required|string|max:20',
            'units.*.isi' => 'required|numeric|min:0.001',
            'units.*.grosir' => 'nullable|array',
            'units.*.grosir.*.min_qty' => 'required|numeric|min:0.001',
            'units.*.grosir.*.harga' => 'required|numeric|min:0',
            'units.*.prices' => 'required|array|min:1',
            'units.*.prices.*.min_qty' => 'required|numeric|min:0.001',
            'units.*.prices.*.harga' => 'required|numeric|min:0',
        ];
    }

    private function messages(): array
    {
        return [
            'gambar.image' => 'File foto harus berupa gambar (JPG, PNG, atau WebP).',
            'gambar.mimes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'gambar.max' => 'Ukuran foto maksimal 2 MB.',
            'gambar.uploaded' => 'Foto gagal diunggah. Ukurannya mungkin terlalu besar untuk server.',
            'units.*.grosir.*.min_qty.required' => 'Tingkat harga grosir: isi "mulai qty".',
            'units.*.grosir.*.harga.required' => 'Tingkat harga grosir: isi harganya.',
        ];
    }

    /**
     * Baris pertama = satuan terkecil (isi 1).
     * Nama satuan tidak boleh kembar, dan satuan besar harus berisi lebih dari 1.
     */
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

        foreach ($units as $i => $u) {
            if ($i > 0 && (float) $u['isi'] <= 1) {
                throw ValidationException::withMessages([
                    'units' => "Isi satuan \"{$u['nama']}\" harus lebih dari 1. Contoh: 1 {$u['nama']} = 10 {$data['satuan_dasar']}.",
                ]);
            }
        }

        return $units;
    }

    /** Harga jual dan harga grosir satuan mana pun tidak boleh lebih rendah dari modalnya. */
    private function checkPrices(array $data): void
    {
        $beli = (float) $data['harga_beli'];
        if ($beli <= 0) {
            return;
        }

        $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');

        foreach ($data['units'] as $u) {
            $isi = (float) $u['isi'];
            $modal = $beli * $isi;
            $termurah = min(array_map(fn ($p) => (float) $p['harga'], $u['prices']));

            if ($termurah + 0.0001 < $modal) {
                throw ValidationException::withMessages([
                    'harga_beli' => "Harga jual {$u['nama']} ({$rp($termurah)}) lebih rendah dari modalnya ({$rp($modal)}). "
                        . "Cek harga beli: isi per {$data['satuan_dasar']}, bukan per slop atau kardus. "
                        . "Harga beli saat ini {$rp($beli)} per {$data['satuan_dasar']}.",
                ]);
            }

            $tingkat = $this->grosirTiers($u);
            $dipakai = [];
            foreach ($tingkat as $g) {
                $kunci = rtrim(rtrim(number_format((float) $g['min_qty'], 3, '.', ''), '0'), '.');
                if (isset($dipakai[$kunci])) {
                    throw ValidationException::withMessages([
                        'units' => "Harga grosir {$u['nama']}: ada dua tingkat dengan \"mulai qty\" yang sama ({$kunci}).",
                    ]);
                }
                $dipakai[$kunci] = true;

                if ((float) $g['harga'] + 0.0001 < $modal) {
                    throw ValidationException::withMessages([
                        'harga_beli' => "Harga grosir {$u['nama']} mulai {$kunci} ({$rp($g['harga'])}) lebih rendah dari modalnya ({$rp($modal)}). "
                            . "Naikkan harga grosirnya atau cek harga beli.",
                    ]);
                }
            }
        }
    }

    /** Tingkat harga grosir satu satuan, urut dari qty terkecil. Kosong = tidak ada harga grosir. */
    private function grosirTiers(array $u): array
    {
        $tingkat = array_values(array_filter($u['grosir'] ?? [], fn ($g) => isset($g['min_qty'], $g['harga'])
            && $g['min_qty'] !== '' && $g['harga'] !== ''));
        usort($tingkat, fn ($a, $b) => (float) $a['min_qty'] <=> (float) $b['min_qty']);

        return $tingkat;
    }

    private function saveUnits(Product $product, array $units): void
    {
        foreach ($units as $u) {
            $tingkat = $this->grosirTiers($u);

            $unit = $product->units()->create([
                'nama' => trim($u['nama']),
                'isi' => $u['isi'],
                // harga grosir tingkat pertama, disimpan juga di kolom lama sebagai acuan cepat
                'harga_grosir' => $tingkat ? $tingkat[0]['harga'] : null,
            ]);
            foreach ($u['prices'] as $p) {
                $unit->prices()->create(['min_qty' => $p['min_qty'], 'harga' => $p['harga']]);
            }
            foreach ($tingkat as $g) {
                $unit->grosirPrices()->create(['min_qty' => $g['min_qty'], 'harga' => $g['harga']]);
            }
        }
    }
}