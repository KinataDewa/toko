@php
    $input = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20';
    $label = 'block text-sm font-medium text-slate-700';
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $tipeLabel = ['masuk' => 'Stok masuk', 'keluar' => 'Terjual', 'batal' => 'Batal jual', 'koreksi' => 'Koreksi'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Stok masuk</h1>
        <p class="text-sm text-slate-500">Catat barang yang datang. Harga beli menempel pada stok yang masuk ini, harga jual berlaku untuk semua stok.</p>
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
                    r.prices = this.pricesFor(r.product_id, o.prices);
                    return r;
                },
                // salinan tingkat harga jual produk (bisa diedit); old = isian sebelumnya kalau validasi gagal
                pricesFor(productId, old) {
                    const p = this.products.find(x => String(x.id) === String(productId));
                    if (!p) { return []; }
                    return p.units.map(u => ({
                        id: u.id,
                        nama: u.nama,
                        isi: u.isi,
                        tiers: u.prices.map((t, ti) => ({
                            min_qty: t.min_qty,
                            harga: (old && old[u.id] && old[u.id][ti] && old[u.id][ti].harga !== undefined) ? old[u.id][ti].harga : t.harga,
                        })),
                    }));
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
                    r.prices = this.pricesFor(r.product_id, null);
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

    @if ($products->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <div class="font-semibold text-slate-900">Belum ada produk aktif</div>
            <p class="mt-1 text-sm text-slate-500">Tambahkan produk dulu di menu Produk, baru catat stok masuk.</p>
            <a href="{{ route('products.create') }}" class="mt-4 inline-block rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Tambah produk</a>
        </div>
    @else
        <form method="POST" action="{{ route('stock.store') }}"
              x-data="stockForm({{ Js::from($products) }}, {{ Js::from(old('items')) }})"
              class="mx-auto max-w-4xl space-y-4">
            @csrf

            <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="font-semibold text-slate-900">Barang yang datang</h2>

                <template x-for="(r, i) in rows" :key="i">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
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
                                <input type="number" step="any" min="0" inputmode="decimal" placeholder="kosong = harga beli produk"
                                       :name="`items[${i}][harga_beli]`" x-model="r.harga_beli" class="{{ $input }}">
                            </div>

                            {{-- Tombol mode satuan --}}
                            <div class="sm:col-span-12">
                                <label class="{{ $label }}">Hitung per</label>
                                <input type="hidden" :name="`items[${i}][unit_id]`" :value="r.unit_id">

                                <div class="mt-1 flex flex-wrap gap-2">
                                    <template x-for="u in unitsOf(r)" :key="u.id">
                                        <button type="button" @click="setUnit(r, u)"
                                                :class="String(r.unit_id) === String(u.id)
                                                    ? 'bg-emerald-600 text-white shadow-sm'
                                                    : 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-100'"
                                                class="rounded-xl px-4 py-2 text-sm font-medium transition">
                                            <span x-text="u.nama.charAt(0).toUpperCase() + u.nama.slice(1)"></span>
                                            <span x-show="u.isi > 1" class="ml-1 text-xs opacity-75" x-text="'(isi ' + fmt(u.isi) + ')'"></span>
                                        </button>
                                    </template>
                                    <span x-show="! product(r)" class="py-2 text-sm text-slate-400">Pilih produk dulu.</span>
                                </div>
                            </div>

                            {{-- Harga jual --}}
                            <div class="sm:col-span-12" x-show="product(r)">
                                <div class="{{ $label }}">Harga jual</div>
                                <p class="mb-2 text-xs text-slate-500">
                                    Ubah kalau harga berubah. Berlaku untuk semua stok (lama dan baru) mulai transaksi berikutnya, naik atau turun.
                                    Transaksi yang sudah terjadi tidak berubah.
                                </p>
                                <div class="grid gap-3 sm:grid-cols-2">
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
                                                           class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                                                </div>
                                            </template>
                                            <p x-show="rugi(r, u)" class="mt-2 text-xs font-medium text-red-600">Harga jual lebih rendah dari modal.</p>
                                        </div>
                                    </template>
                                </div>
                                <p class="mt-2 text-xs text-slate-400">Menambah atau menghapus tingkat harga dilakukan di menu Produk → Edit.</p>
                            </div>
                        </div>

                        {{-- Pratinjau hasil --}}
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                            <div>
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
                            <button type="button" x-show="rows.length > 1" @click="removeRow(i)"
                                    class="rounded-lg px-2 py-1 font-medium text-red-600 hover:bg-red-50">Hapus baris</button>
                        </div>
                    </div>
                </template>

                <button type="button" @click="addRow()"
                        class="inline-flex items-center gap-2 rounded-xl border border-dashed border-emerald-300 px-4 py-2.5 text-sm font-medium text-emerald-700 hover:bg-emerald-50">
                    + Tambah barang
                </button>

                <div>
                    <label for="catatan" class="{{ $label }}">Catatan <span class="font-normal text-slate-400">(opsional, mis. nama supplier)</span></label>
                    <input id="catatan" name="catatan" type="text" value="{{ old('catatan') }}" maxlength="255" class="{{ $input }}">
                </div>
            </section>

            <div class="sticky bottom-0 -mx-4 flex items-center justify-end border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border">
                <button type="submit" class="rounded-xl bg-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">
                    Simpan stok masuk
                </button>
            </div>
        </form>
    @endif

    {{-- Lot stok aktif --}}
    <section class="mx-auto mt-8 max-w-4xl">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold text-slate-900">Lot stok aktif <span class="text-xs font-normal text-slate-400">(yang paling atas terjual duluan)</span></h2>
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
                            <td class="whitespace-nowrap px-4 py-3 text-right">{{ $rp($l->harga_beli) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-slate-900">{{ $rp($l->qty_sisa * $l->harga_beli) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada lot stok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Riwayat --}}
    <section class="mx-auto mt-8 max-w-4xl">
        <h2 class="mb-3 font-semibold text-slate-900">Riwayat stok terbaru</h2>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Produk</th>
                        <th class="px-4 py-3">Jumlah</th>
                        <th class="px-4 py-3">Stok setelah</th>
                        <th class="px-4 py-3">Oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($movements as $m)
                        <tr>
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
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada catatan stok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-app-layout>