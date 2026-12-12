@php
    $input = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15 read-only:bg-slate-100 read-only:text-slate-500';
    $inputBare = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15 read-only:bg-slate-100 read-only:text-slate-500';
    $label = 'block text-sm font-medium text-slate-700';

    $product = $product ?? null;
    $kunciSatuan = $product && (float) $product->stok > 0;
    $fotoSekarang = $product?->gambar ? '/storage/' . $product->gambar : null;

    $initialUnits = old('units');
    if ($initialUnits === null && $product) {
        $initialUnits = $product->units->map(fn ($u) => [
            'nama' => $u->nama,
            'isi' => (float) $u->isi,
            'grosir' => $u->grosirPrices->map(fn ($g) => [
                'min_qty' => (float) $g->min_qty,
                'harga' => (float) $g->harga,
            ])->values(),
            'prices' => $u->prices->map(fn ($p) => [
                'min_qty' => (float) $p->min_qty,
                'harga' => (float) $p->harga,
            ])->values(),
        ])->values();
    }
@endphp

<script>
    function productForm(initialUnits, initialSatuan, initialFoto) {
        return {
            satuan: initialSatuan || 'bungkus',
            foto: initialFoto || null,
            hapusFoto: false,
            units: (initialUnits && initialUnits.length) ? initialUnits
                : [{ nama: 'bungkus', isi: 1, grosir: [], prices: [{ min_qty: 1, harga: '' }] }],
            init() {
                this.units[0].isi = 1;
                this.units[0].nama = this.satuan;
                this.units.forEach(u => { if (!Array.isArray(u.grosir)) { u.grosir = []; } });
                this.$watch('satuan', v => { this.units[0].nama = v; });
            },
            pilihFoto(e) {
                const f = e.target.files[0];
                this.hapusFoto = false;
                this.foto = f ? URL.createObjectURL(f) : (initialFoto || null);
            },
            addUnit() { this.units.push({ nama: '', isi: '', grosir: [], prices: [{ min_qty: 1, harga: '' }] }); },
            removeUnit(i) { this.units.splice(i, 1); },
            addPrice(u) { u.prices.push({ min_qty: '', harga: '' }); },
            removePrice(u, j) { u.prices.splice(j, 1); },
            addGrosir(u) { u.grosir.push({ min_qty: u.grosir.length ? '' : 1, harga: '' }); },
            removeGrosir(u, j) {
                u.grosir.splice(j, 1);
                if (u.grosir.length) { u.grosir[0].min_qty = 1; }
            },
        };
    }
</script>

@if ($errors->any())
    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        <div class="font-semibold">Ada isian yang perlu diperbaiki:</div>
        <ul class="mt-1 list-disc space-y-0.5 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $action }}" enctype="multipart/form-data"
      x-data="productForm({{ Js::from($initialUnits) }}, {{ Js::from(old('satuan_dasar', $product?->satuan_dasar ?? 'bungkus')) }}, {{ Js::from($fotoSekarang) }})"
      class="mx-auto max-w-4xl space-y-5">
    @csrf
    @if ($httpMethod !== 'POST')
        @method($httpMethod)
    @endif

    {{-- Informasi produk --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="font-semibold text-slate-900">Informasi produk</h2>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="nama" class="{{ $label }}">Nama produk</label>
                <input id="nama" name="nama" type="text" value="{{ old('nama', $product?->nama) }}" required
                       placeholder="Contoh: Indomie Goreng" class="{{ $input }}">
            </div>

            <div>
                <label for="kategori" class="{{ $label }}">Kategori</label>
                <select id="kategori" name="kategori" class="{{ $input }}">
                    <option value="rokok" @selected(old('kategori', $product?->kategori) === 'rokok')>Rokok</option>
                    <option value="sembako" @selected(old('kategori', $product?->kategori ?? 'sembako') === 'sembako')>Sembako</option>
                </select>
            </div>

            <div>
                <label for="barcode" class="{{ $label }}">Barcode <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                <input id="barcode" name="barcode" type="text" value="{{ old('barcode', $product?->barcode) }}" class="{{ $input }}">
            </div>

            <div>
                <label for="satuan_dasar" class="{{ $label }}">Satuan terkecil</label>
                <input id="satuan_dasar" name="satuan_dasar" type="text" x-model="satuan" required
                       placeholder="bungkus / pcs / kg" {{ $kunciSatuan ? 'readonly' : '' }} class="{{ $input }}">
                <p class="mt-1 text-xs text-slate-500">
                    {{ $kunciSatuan ? 'Dikunci karena produk ini sudah punya stok.' : 'Stok selalu dihitung dalam satuan ini.' }}
                </p>
            </div>

            <div>
                <label for="harga_beli" class="{{ $label }}">Harga beli acuan per satuan terkecil (Rp)</label>
                <input id="harga_beli" name="harga_beli" type="number" step="any" min="0" inputmode="decimal"
                       value="{{ old('harga_beli', $product?->harga_beli) }}" required class="{{ $input }}">
                <p class="mt-1 text-xs text-slate-500">Jadi isian otomatis di Stok Masuk. Modal tiap stok tersimpan sendiri saat stok masuk.</p>
            </div>

            <div>
                <label for="stok_minimum" class="{{ $label }}">Batas stok menipis</label>
                <input id="stok_minimum" name="stok_minimum" type="number" step="any" min="0" inputmode="decimal"
                       value="{{ old('stok_minimum', $product?->stok_minimum ?? 0) }}" class="{{ $input }}">
                <p class="mt-1 text-xs text-slate-500">Dalam satuan terkecil.</p>
            </div>

            <div class="flex items-center">
                <label class="inline-flex items-start gap-3 text-sm text-slate-700">
                    <input type="hidden" name="boleh_desimal" value="0">
                    <input type="checkbox" name="boleh_desimal" value="1" @checked(old('boleh_desimal', $product?->boleh_desimal))
                           class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-800 focus:ring-blue-700">
                    <span>Boleh desimal<br><span class="text-xs text-slate-500">Untuk barang timbangan, mis. 2,5 kg</span></span>
                </label>
            </div>
        </div>
    </section>

    {{-- Foto produk --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="font-semibold text-slate-900">Foto produk <span class="text-sm font-normal text-slate-400">(boleh kosong)</span></h2>

        <div class="mt-4 flex flex-wrap items-center gap-5">
            <div class="grid h-28 w-28 shrink-0 place-items-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
                <img x-show="foto && !hapusFoto" :src="foto" alt="Foto produk" class="h-full w-full object-cover">
                <svg x-show="!foto || hapusFoto" class="h-9 w-9 text-slate-300" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 16l-5-5-8 8"/>
                </svg>
            </div>

            <div class="space-y-2">
                <label for="gambar" class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-blue-800 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">
                    <span x-text="foto && !hapusFoto ? 'Ganti foto' : 'Pilih atau ambil foto'"></span>
                </label>
                <input id="gambar" name="gambar" type="file" accept="image/*" class="sr-only" @change="pilihFoto($event)">
                <p class="text-xs text-slate-500">JPG, PNG, atau WebP, maksimal 2 MB. Otomatis diperkecil. Di tablet bisa langsung memotret.</p>

                @if ($fotoSekarang)
                    <label class="inline-flex items-center gap-2 text-sm text-red-600">
                        <input type="checkbox" name="hapus_gambar" value="1" x-model="hapusFoto"
                               class="h-4 w-4 rounded border-slate-300 text-red-600 focus:ring-red-600">
                        Hapus foto
                    </label>
                @endif
            </div>
        </div>
    </section>

    {{-- Satuan & harga --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="font-semibold text-slate-900">Satuan jual &amp; harga</h2>
        <p class="mt-1 text-sm text-slate-500">
            Baris pertama adalah satuan terkecil (per <b x-text="satuan || 'bungkus'"></b>).
            Untuk jual per kardus, slop, atau bal, klik <b>+ Tambah satuan besar</b> lalu isi
            <b>1 kardus = berapa <span x-text="satuan || 'bungkus'"></span></b>. Isinya boleh beda di tiap produk.
        </p>

        <div class="mt-5 space-y-4">
            <template x-for="(u, i) in units" :key="i">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <div class="grid gap-3 sm:grid-cols-12 sm:items-end">
                        <div class="sm:col-span-4">
                            <label class="{{ $label }}">
                                Nama satuan
                                <span x-show="i === 0" class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-blue-800">terkecil</span>
                            </label>
                            <input type="text" :name="`units[${i}][nama]`" x-model="u.nama" :readonly="i === 0" required
                                   placeholder="kardus / slop / bal" class="{{ $input }}">
                        </div>

                        <div class="sm:col-span-6">
                            <label class="{{ $label }}">Isi</label>
                            <div class="mt-1 flex items-center gap-2">
                                <span class="whitespace-nowrap text-sm text-slate-600">1 <b x-text="u.nama || '…'"></b> =</span>
                                <div class="w-28 shrink-0">
                                    <input type="number" step="any" min="0.001" inputmode="decimal"
                                           :name="`units[${i}][isi]`" x-model="u.isi" :readonly="i === 0" required
                                           placeholder="40" class="{{ $inputBare }}">
                                </div>
                                <span class="text-sm text-slate-600" x-text="satuan || 'bungkus'"></span>
                            </div>
                        </div>

                        <div class="flex sm:col-span-2 sm:justify-end">
                            <button type="button" x-show="i > 0" @click="removeUnit(i)"
                                    class="rounded-lg px-3 py-2 text-sm font-medium text-red-600 hover:bg-red-50">Hapus satuan</button>
                        </div>
                    </div>

                    <div class="mt-4 space-y-2">
                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                            Harga jual per <span x-text="u.nama || 'satuan ini'"></span>
                        </div>
                        <template x-for="(p, j) in u.prices" :key="j">
                            <div class="flex items-end gap-2">
                                <div class="w-28 shrink-0">
                                    <label class="text-xs text-slate-600">Mulai qty</label>
                                    <input type="number" step="any" min="0.001" inputmode="decimal"
                                           :name="`units[${i}][prices][${j}][min_qty]`" x-model="p.min_qty" required class="{{ $input }}">
                                </div>
                                <div class="flex-1">
                                    <label class="text-xs text-slate-600" x-text="'Harga per ' + (u.nama || 'satuan') + ' (Rp)'"></label>
                                    <input type="number" step="any" min="0" inputmode="decimal"
                                           :name="`units[${i}][prices][${j}][harga]`" x-model="p.harga" required class="{{ $input }}">
                                </div>
                                <button type="button" x-show="u.prices.length > 1" @click="removePrice(u, j)"
                                        class="mb-1.5 rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Hapus tingkat harga">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                </button>
                            </div>
                        </template>
                        <button type="button" @click="addPrice(u)" class="text-sm font-medium text-blue-800 hover:underline">
                            + Tambah tingkat harga (harga lebih murah kalau beli banyak)
                        </button>
                    </div>

                    {{-- Harga grosir bertingkat --}}
                    <div class="mt-4 rounded-xl bg-white p-3 ring-1 ring-blue-200 sm:p-4">
                        <div class="text-sm font-semibold text-blue-900" x-text="'Harga grosir per ' + (u.nama || 'satuan')"></div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Dipakai kalau kasir memilih harga Grosir. Tingkat pertama berlaku berapa pun jumlah belinya
                            (3 atau 4 pun tetap grosir). Tingkat berikutnya untuk pembelian lebih banyak. Tidak boleh di bawah modal.
                        </p>

                        <div class="mt-3 space-y-2">
                            <template x-for="(g, j) in u.grosir" :key="j">
                                <div class="flex items-end gap-2">
                                    <div class="w-28 shrink-0">
                                        <label class="text-xs text-slate-600">Mulai qty</label>
                                        <input type="number" step="any" min="0.001" inputmode="decimal"
                                               :name="`units[${i}][grosir][${j}][min_qty]`" x-model="g.min_qty" :readonly="j === 0" required class="{{ $input }}">
                                    </div>
                                    <div class="flex-1">
                                        <label class="text-xs text-slate-600" x-text="'Harga grosir per ' + (u.nama || 'satuan') + ' (Rp)'"></label>
                                        <input type="number" step="any" min="0" inputmode="decimal"
                                               :name="`units[${i}][grosir][${j}][harga]`" x-model="g.harga" required class="{{ $input }}">
                                    </div>
                                    <button type="button" @click="removeGrosir(u, j)"
                                            class="mb-1.5 rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Hapus tingkat grosir">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                    </button>
                                </div>
                            </template>
                        </div>

                        <p x-show="u.grosir.length === 0" class="mt-2 text-sm text-slate-500">Belum ada harga grosir untuk satuan ini.</p>
                        <button type="button" @click="addGrosir(u)" class="mt-2 text-sm font-medium text-blue-800 hover:underline"
                                x-text="u.grosir.length === 0 ? '+ Tambah harga grosir' : '+ Tambah tingkat grosir (lebih murah kalau beli banyak)'"></button>
                    </div>
                </div>
            </template>
        </div>

        <button type="button" @click="addUnit()"
                class="mt-4 inline-flex items-center gap-2 rounded-xl border border-dashed border-blue-300 px-4 py-2.5 text-sm font-medium text-blue-800 hover:bg-blue-50">
            + Tambah satuan besar (kardus / slop / bal)
        </button>
    </section>

    {{-- Tombol simpan --}}
    <div class="sticky bottom-0 -mx-4 flex items-center justify-end gap-3 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border">
        <a href="{{ route('products.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100">Batal</a>
        <button type="submit" class="rounded-xl bg-blue-800 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-900">
            {{ $submit }}
        </button>
    </div>
</form>