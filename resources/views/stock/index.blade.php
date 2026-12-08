@php
    $input = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20';
    $label = 'block text-sm font-medium text-slate-700';
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
    $tipeLabel = ['masuk' => 'Stok masuk', 'keluar' => 'Terjual', 'batal' => 'Batal jual', 'koreksi' => 'Koreksi'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Stok masuk</h1>
        <p class="text-sm text-slate-500">Catat barang yang datang. Pilih mau dihitung per slop, per bungkus, atau per bal.</p>
    </x-slot>

    <script>
        function stockForm(products, oldRows) {
            return {
                products: products,
                rows: (oldRows && oldRows.length) ? oldRows : [{ product_id: '', unit_id: '', jumlah: '', harga_beli: '' }],

                fmt(n) { return (Math.round(Number(n) * 1000) / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 }); },
                product(r) { return this.products.find(p => String(p.id) === String(r.product_id)); },
                unitsOf(r) { const p = this.product(r); return p ? p.units : []; },
                unit(r) { return this.unitsOf(r).find(u => String(u.id) === String(r.unit_id)); },

                // pilih produk -> otomatis pakai satuan TERBESAR (bal/slop)
                onProduct(r) {
                    const p = this.product(r);
                    r.unit_id = (p && p.units.length) ? p.units[p.units.length - 1].id : '';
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
                addRow() { this.rows.push({ product_id: '', unit_id: '', jumlah: '', harga_beli: '' }); },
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

                            {{-- Harga beli (opsional) --}}
                            <div class="sm:col-span-3">
                                <label class="{{ $label }}" x-text="unit(r) ? 'Harga beli / ' + unit(r).nama : 'Harga beli'"></label>
                                <input type="number" step="any" min="0" inputmode="decimal" placeholder="opsional"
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