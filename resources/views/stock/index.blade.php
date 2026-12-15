@php
    $input = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15';
    $label = 'block text-sm font-medium text-slate-700';
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $tipeLabel = ['masuk' => 'Stok masuk', 'keluar' => 'Terjual', 'batal' => 'Batal jual', 'koreksi' => 'Koreksi'];
    $filters = ['semua' => 'Semua', 'masuk' => 'Masuk', 'keluar' => 'Terjual', 'koreksi' => 'Koreksi', 'batal' => 'Batal'];
    $isSuperAdmin = auth()->user()->isSuperAdmin();
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Stok masuk</h1>
        <p class="text-sm text-slate-500">Catat barang yang datang. Harga beli menempel pada stok yang masuk, harga jual dan harga grosir berlaku untuk semua stok.</p>
    </x-slot>

    <script>
        function stockForm(products, oldRows) {
            return {
                products: products,
                rows: [],

                init() {
                    const olds = (oldRows && oldRows.length) ? oldRows : [null];
                    olds.forEach(o => this.rows.push(this.makeRow(o)));
                },
                makeRow(o) {
                    const r = { product_id: '', unit_id: '', jumlah: '', harga_beli: '', prices: [] };
                    if (!o) { return r; }
                    r.product_id = o.product_id || '';
                    r.unit_id = o.unit_id || '';
                    r.jumlah = o.jumlah || '';
                    r.harga_beli = (o.harga_beli === null || o.harga_beli === undefined) ? '' : o.harga_beli;
                    r.prices = this.pricesFor(r.product_id, o.prices, o.grosir);
                    return r;
                },
                // salinan tingkat harga jual + harga grosir produk (bisa diedit); old = isian sebelumnya kalau validasi gagal
                pricesFor(productId, old, oldGrosir) {
                    const p = this.products.find(x => String(x.id) === String(productId));
                    if (!p) { return []; }
                    return p.units.map(u => {
                        const dasarGrosir = (u.grosir && u.grosir.length) ? u.grosir : [{ min_qty: 1, harga: '' }];
                        return {
                            id: u.id,
                            nama: u.nama,
                            isi: u.isi,
                            grosir: dasarGrosir.map((t, ti) => {
                                let harga = t.harga;
                                if (oldGrosir && oldGrosir[u.id] && oldGrosir[u.id][ti] && oldGrosir[u.id][ti].harga !== undefined) {
                                    harga = oldGrosir[u.id][ti].harga;
                                }
                                return { min_qty: t.min_qty, harga: (harga === null || harga === undefined) ? '' : harga };
                            }),
                            tiers: u.prices.map((t, ti) => ({
                                min_qty: t.min_qty,
                                harga: (old && old[u.id] && old[u.id][ti] && old[u.id][ti].harga !== undefined) ? old[u.id][ti].harga : t.harga,
                            })),
                        };
                    });
                },

                fmt(n) { return (Math.round(Number(n) * 1000) / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 }); },
                rp(n) { return 'Rp' + Math.round(Number(n) || 0).toLocaleString('id-ID'); },
                product(r) { return this.products.find(p => String(p.id) === String(r.product_id)); },
                unitsOf(r) { const p = this.product(r); return p ? p.units : []; },
                unit(r) { return this.unitsOf(r).find(u => String(u.id) === String(r.unit_id)); },

                // pilih produk -> otomatis pakai satuan TERBESAR (bal/slop)
                onProduct(r) {
                    const p = this.product(r);
                    r.unit_id = (p && p.units.length) ? p.units[p.units.length - 1].id : '';
                    r.prices = this.pricesFor(r.product_id, null, null);
                    this.suggest(r);
                },
                setUnit(r, u) {
                    r.unit_id = u.id;
                    this.suggest(r);
                },
                suggest(r) {
                    const p = this.product(r), u = this.unit(r);
                    r.harga_beli = (p && u && p.harga_beli > 0) ? Math.round(p.harga_beli * u.isi) : '';
                },
                qtyDasar(r) {
                    const u = this.unit(r);
                    return (u && r.jumlah) ? Number(r.jumlah) * u.isi : 0;
                },

                // modal per satuan terkecil untuk stok yang masuk ini
                beliDasar(r) {
                    const p = this.product(r), u = this.unit(r);
                    if (!p) { return 0; }
                    if (r.harga_beli !== '' && r.harga_beli !== null && u) { return Number(r.harga_beli) / u.isi; }
                    return p.harga_beli;
                },
                modalUnit(r, u) { return this.beliDasar(r) * u.isi; },
                termurah(u) {
                    if (!u.tiers.length) { return Infinity; }
                    return Math.min(...u.tiers.map(t => Number(t.harga) || 0));
                },
                rugi(r, u) { return this.modalUnit(r, u) > 0 && this.termurah(u) + 0.0001 < this.modalUnit(r, u); },
                rugiGrosir(r, u) {
                    const m = this.modalUnit(r, u);
                    return m > 0 && u.grosir.some(t => t.harga !== '' && t.harga !== null && Number(t.harga) + 0.0001 < m);
                },

                addRow() { this.rows.push(this.makeRow(null)); },
                removeRow(i) { this.rows.splice(i, 1); },
            };
        }
    </script>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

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

    <div x-data="{ tab: 'form' }">
        {{-- Tab --}}
        <div class="mb-5 inline-flex max-w-full overflow-x-auto rounded-xl bg-slate-200/70 p-1 text-sm">
            <button type="button" @click="tab = 'form'"
                    :class="tab === 'form' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    class="shrink-0 rounded-lg px-4 py-1.5 font-medium transition">Catat stok</button>
            <button type="button" @click="tab = 'lot'"
                    :class="tab === 'lot' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    class="shrink-0 rounded-lg px-4 py-1.5 font-medium transition">
                Lot stok aktif <span class="ml-1 rounded-full bg-slate-300/70 px-1.5 text-xs">{{ $lots->count() }}</span>
            </button>
            <button type="button" @click="tab = 'riwayat'"
                    :class="tab === 'riwayat' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    class="shrink-0 rounded-lg px-4 py-1.5 font-medium transition">Riwayat</button>
        </div>

        {{-- ===== Catat stok ===== --}}
        <div x-show="tab === 'form'" class="max-w-5xl">
            @if ($products->isEmpty())
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <div class="font-semibold text-slate-900">Belum ada produk aktif</div>
                    <p class="mt-1 text-sm text-slate-500">Tambahkan produk dulu di menu Produk, baru catat stok masuk.</p>
                    <a href="{{ route('products.create') }}" class="mt-4 inline-block rounded-xl bg-blue-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900">Tambah produk</a>
                </div>
            @else
                <form method="POST" action="{{ route('stock.store') }}"
                      x-data="stockForm({{ Js::from($products) }}, {{ Js::from(old('items')) }})"
                      class="space-y-4">
                    @csrf

                    <template x-for="(r, i) in rows" :key="i">
                        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                            <div class="mb-3 flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wide text-slate-400" x-text="'Barang ' + (i + 1)"></span>
                                <button type="button" x-show="rows.length > 1" @click="removeRow(i)"
                                        class="rounded-lg px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50">Hapus</button>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-12">
                                {{-- Produk --}}
                                <div class="sm:col-span-6">
                                    <label class="{{ $label }}">Produk</label>
                                    <select :name="`items[${i}][product_id]`" x-model="r.product_id" @change="onProduct(r)" required class="{{ $input }}">
                                        <option value="">Pilih produk…</option>
                                        <template x-for="p in products" :key="p.id">
                                            <option :value="p.id" :selected="String(p.id) === String(r.product_id)" x-text="p.nama"></option>
                                        </template>
                                    </select>
                                    <p x-show="product(r)" class="mt-1 text-xs text-slate-500"
                                       x-text="product(r) ? 'Stok sekarang ' + fmt(product(r).stok) + ' ' + product(r).satuan_dasar : ''"></p>
                                </div>

                                {{-- Jumlah --}}
                                <div class="sm:col-span-3">
                                    <label class="{{ $label }}" x-text="unit(r) ? 'Jumlah (' + unit(r).nama + ')' : 'Jumlah'"></label>
                                    <input type="number" step="any" min="0" inputmode="decimal"
                                           :name="`items[${i}][jumlah]`" x-model="r.jumlah" required class="{{ $input }}">
                                </div>

                                {{-- Harga beli --}}
                                <div class="sm:col-span-3">
                                    <label class="{{ $label }}" x-text="unit(r) ? 'Harga beli / ' + unit(r).nama : 'Harga beli'"></label>
                                    <input type="number" step="any" min="0" inputmode="decimal" placeholder="kosong = harga acuan"
                                           :name="`items[${i}][harga_beli]`" x-model="r.harga_beli" class="{{ $input }}">
                                </div>

                                {{-- Mode satuan --}}
                                <div class="sm:col-span-12">
                                    <label class="{{ $label }}">Hitung per</label>
                                    <input type="hidden" :name="`items[${i}][unit_id]`" :value="r.unit_id">

                                    <div class="mt-1 flex flex-wrap gap-2">
                                        <template x-for="u in unitsOf(r)" :key="u.id">
                                            <button type="button" @click="setUnit(r, u)"
                                                    :class="String(r.unit_id) === String(u.id)
                                                        ? 'bg-blue-800 text-white shadow-sm'
                                                        : 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-100'"
                                                    class="rounded-xl px-4 py-2 text-sm font-medium transition">
                                                <span x-text="u.nama.charAt(0).toUpperCase() + u.nama.slice(1)"></span>
                                                <span x-show="u.isi > 1" class="ml-1 text-xs opacity-75" x-text="'(isi ' + fmt(u.isi) + ')'"></span>
                                            </button>
                                        </template>
                                        <span x-show="! product(r)" class="py-2 text-sm text-slate-400">Pilih produk dulu.</span>
                                    </div>
                                </div>

                                {{-- Harga jual & grosir --}}
                                <div class="sm:col-span-12" x-show="product(r)">
                                    <div class="rounded-xl bg-slate-50 p-3 sm:p-4">
                                        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                                            <div class="text-sm font-semibold text-slate-800">Harga jual dan harga grosir</div>
                                            <div class="text-xs text-slate-500">Ubah kalau harga berubah. Berlaku untuk semua stok mulai transaksi berikutnya.</div>
                                        </div>
                                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                            <template x-for="u in r.prices" :key="u.id">
                                                <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                                                    <div class="flex items-baseline justify-between gap-2 text-sm">
                                                        <span class="font-medium text-slate-800" x-text="u.nama + (u.isi > 1 ? ' (isi ' + fmt(u.isi) + ')' : '')"></span>
                                                        <span class="text-xs text-slate-500" x-text="'Modal ' + rp(modalUnit(r, u))"></span>
                                                    </div>
                                                    <template x-for="(t, ti) in u.tiers" :key="ti">
                                                        <div class="mt-2 flex items-center gap-2">
                                                            <input type="hidden" :name="`items[${i}][prices][${u.id}][${ti}][min_qty]`" :value="t.min_qty">
                                                            <span class="w-28 shrink-0 text-xs text-slate-500" x-text="'mulai ' + fmt(t.min_qty) + ' ' + u.nama"></span>
                                                            <input type="number" step="any" min="0" inputmode="decimal"
                                                                   :name="`items[${i}][prices][${u.id}][${ti}][harga]`" x-model="t.harga"
                                                                   class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15">
                                                        </div>
                                                    </template>
                                                    <p x-show="rugi(r, u)" class="mt-2 text-xs font-medium text-red-600">Harga jual lebih rendah dari modal.</p>
                                                    {{-- Harga grosir bertingkat --}}
                                                    <div class="mt-3 border-t border-slate-100 pt-3">
                                                        <div class="text-xs font-semibold text-blue-900">Harga grosir</div>
                                                        <template x-for="(t, ti) in u.grosir" :key="ti">
                                                            <div class="mt-2 flex items-center gap-2">
                                                                <input type="hidden" :name="`items[${i}][grosir][${u.id}][${ti}][min_qty]`" :value="t.min_qty">
                                                                <span class="w-28 shrink-0 text-xs text-slate-500" x-text="'mulai ' + fmt(t.min_qty) + ' ' + u.nama"></span>
                                                                <input type="number" step="any" min="0" inputmode="decimal" placeholder="kosong = tidak ada"
                                                                       :name="`items[${i}][grosir][${u.id}][${ti}][harga]`" x-model="t.harga"
                                                                       class="block w-full rounded-xl border border-blue-200 bg-white px-3 py-2 text-sm shadow-sm focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15">
                                                            </div>
                                                        </template>
                                                        <p x-show="rugiGrosir(r, u)" class="mt-2 text-xs font-medium text-red-600">Harga grosir lebih rendah dari modal.</p>
                                                    </div>
                                                    <p x-show="rugiGrosir(r, u)" class="mt-2 text-xs font-medium text-red-600">Harga grosir lebih rendah dari modal.</p>
                                                </div>
                                            </template>
                                        </div>
                                        <p class="mt-2 text-xs text-slate-400">Menambah tingkat harga atau tingkat grosir baru dilakukan di menu Produk → Edit. Mengosongkan harga grosir menghapus tingkat itu.</p>
                                    </div>
                                </div>
                            </div>

                            {{-- Pratinjau hasil --}}
                            <div class="mt-3 text-xs text-slate-500">
                                <template x-if="product(r) && unit(r) && Number(r.jumlah) > 0">
                                    <span>
                                        <b class="text-slate-800" x-text="fmt(r.jumlah) + ' ' + unit(r).nama"></b>
                                        <template x-if="unit(r).isi > 1">
                                            <span> = <b class="text-slate-800" x-text="fmt(qtyDasar(r)) + ' ' + product(r).satuan_dasar"></b></span>
                                        </template>
                                        · Stok <span x-text="fmt(product(r).stok)"></span> →
                                        <b class="text-emerald-700" x-text="fmt(product(r).stok + qtyDasar(r)) + ' ' + product(r).satuan_dasar"></b>
                                        · Modal stok ini <b class="text-slate-800" x-text="rp(beliDasar(r) * qtyDasar(r))"></b>
                                    </span>
                                </template>
                            </div>
                        </section>
                    </template>

                    <button type="button" @click="addRow()"
                            class="inline-flex items-center gap-2 rounded-xl border border-dashed border-blue-300 bg-white px-4 py-2.5 text-sm font-medium text-blue-800 hover:bg-blue-50">
                        + Tambah barang
                    </button>

                    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <label for="catatan" class="{{ $label }}">Catatan <span class="font-normal text-slate-400">(opsional, mis. nama supplier)</span></label>
                        <input id="catatan" name="catatan" type="text" value="{{ old('catatan') }}" maxlength="255" class="{{ $input }}">
                    </section>

                    <div class="sticky bottom-0 -mx-4 flex items-center justify-between gap-3 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border">
                        <span class="text-sm text-slate-500" x-text="rows.length + ' barang'"></span>
                        <button type="submit" class="rounded-xl bg-blue-800 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">
                            Simpan stok masuk
                        </button>
                    </div>
                </form>
            @endif
        </div>

        {{-- ===== Lot stok aktif ===== --}}
        <section x-show="tab === 'lot'" x-cloak class="max-w-5xl">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <p class="text-sm text-slate-500">Setiap stok masuk punya modalnya sendiri. Lot paling atas terjual duluan.</p>
                <div class="text-sm text-slate-600">Nilai stok (modal asli): <b class="text-slate-900">{{ $rp($nilaiStok) }}</b></div>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Produk</th>
                            <th class="px-4 py-3">Masuk</th>
                            <th class="px-4 py-3 text-right">Sisa</th>
                            <th class="px-4 py-3 text-right">Modal / satuan terkecil</th>
                            <th class="px-4 py-3 text-right">Nilai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($lots as $l)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $l->product->nama }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $l->created_at->format('d/m/Y') }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">{{ $fmt($l->qty_sisa) }} {{ $l->product->satuan_dasar }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600">{{ $rp($l->harga_beli) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-slate-900">{{ $rp($l->qty_sisa * $l->harga_beli) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Belum ada lot stok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ===== Riwayat ===== --}}
        <section x-show="tab === 'riwayat'" x-cloak x-data="{ f: 'semua' }" class="max-w-5xl">
            <div class="mb-3 flex flex-wrap gap-2">
                @foreach ($filters as $k => $v)
                    <button type="button" @click="f = '{{ $k }}'"
                            :class="f === '{{ $k }}' ? 'bg-blue-800 text-white shadow-sm' : 'bg-white text-slate-600 ring-1 ring-slate-300 hover:bg-slate-100'"
                            class="rounded-full px-4 py-1.5 text-sm font-medium transition">{{ $v }}</button>
                @endforeach
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Produk</th>
                            <th class="px-4 py-3">Jumlah</th>
                            <th class="px-4 py-3">Stok setelah</th>
                            <th class="px-4 py-3">Oleh</th>
                            @if ($isSuperAdmin)
                                <th class="px-4 py-3 text-right">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($movements as $m)
                            <tr x-show="f === 'semua' || f === '{{ $m->tipe }}'">
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $m->product->nama }}</div>
                                    <div class="text-xs text-slate-500">
                                        {{ $tipeLabel[$m->tipe] ?? $m->tipe }}@if ($m->catatan) · {{ $m->catatan }}@endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="font-semibold {{ (float) $m->qty >= 0 ? 'text-emerald-700' : 'text-red-600' }}">
                                        {{ (float) $m->qty >= 0 ? '+' : '' }}{{ $fmt((float) $m->qty >= 0 ? abs($m->jumlah) : -abs($m->jumlah)) }} {{ $m->satuan }}
                                    </span>
                                    @if ((float) $m->isi > 1)
                                        <div class="text-xs text-slate-500">= {{ $fmt($m->qty) }} {{ $m->product->satuan_dasar }}</div>
                                    @endif
                                    @if ($m->tipe === 'masuk' && $m->harga_beli !== null)
                                        <div class="text-xs text-slate-500">beli {{ $rp($m->harga_beli) }} / {{ $m->satuan }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $fmt($m->stok_sesudah) }} {{ $m->product->satuan_dasar }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $m->user?->name ?? '-' }}</td>
                                @if ($isSuperAdmin)
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('stock.movements.destroy', $m) }}" class="inline"
                                              onsubmit="return confirm('HAPUS PERMANEN catatan stok ini? Stok barang dan lot TIDAK akan berubah.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-100">Hapus</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $isSuperAdmin ? 6 : 5 }}" class="px-4 py-10 text-center text-slate-500">Belum ada catatan stok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-slate-400">Menampilkan 30 catatan terbaru.</p>
        </section>
    </div>
</x-app-layout>