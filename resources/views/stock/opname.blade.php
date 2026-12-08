@php
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20';
    $label = 'mb-1 block text-sm font-medium text-slate-700';
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Koreksi stok</h1>
        <p class="text-sm text-slate-500">Samakan stok sistem dengan kondisi di rak, atau kurangi stok barang yang diambil atau dibuang.</p>
    </x-slot>

    <script>
        function opnameForm(products, oldItems, oldAlasan, oldMode) {
            return {
                products: products,
                rows: [],
                seq: 0,
                mode: oldMode || 'sisa',
                alasan: oldAlasan || '',
                alasanSisa: ['Hasil hitung fisik', 'Salah input stok', 'Barang rusak', 'Barang hilang'],
                alasanKurangi: ['Pakai sendiri', 'Barang rusak', 'Barang hilang', 'Kedaluwarsa'],

                get alasanCepat() { return this.mode === 'kurangi' ? this.alasanKurangi : this.alasanSisa; },

                init() {
                    (oldItems || []).forEach(it => {
                        const counts = {};
                        Object.keys(it.counts || {}).forEach(k => { counts[k] = it.counts[k]; });
                        this.rows.push({ key: ++this.seq, product_id: it.product_id, counts: counts });
                    });
                    if (this.rows.length === 0) { this.addRow(); }
                    if (!this.alasan) { this.alasan = this.alasanCepat[0]; }
                },

                setMode(m) {
                    const semua = this.alasanSisa.concat(this.alasanKurangi);
                    this.mode = m;
                    if (!this.alasan || semua.includes(this.alasan)) { this.alasan = this.alasanCepat[0]; }
                },

                fmt(n) { return (Math.round(Number(n) * 1000) / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 }); },
                product(r) { return this.products.find(p => String(p.id) === String(r.product_id)); },
                unitsOf(r) { const p = this.product(r); return p ? p.units.slice().reverse() : []; }, // besar -> kecil
                terisi(r) { return Object.values(r.counts).some(v => v !== '' && v !== null && v !== undefined); },

                // jumlah yang diisi, dalam satuan terkecil
                total(r) {
                    return this.unitsOf(r).reduce((a, u) => a + (Number(r.counts[u.id]) || 0) * u.isi, 0);
                },
                // stok baru setelah koreksi
                hasil(r) {
                    const s = this.product(r).stok;
                    const t = this.total(r);
                    return Math.round((this.mode === 'kurangi' ? s - t : t) * 1000) / 1000;
                },
                diff(r) { return Math.round((this.hasil(r) - this.product(r).stok) * 1000) / 1000; },
                diffText(r) {
                    const d = this.diff(r);
                    if (d === 0) { return 'tidak ada perubahan'; }
                    return 'selisih ' + (d > 0 ? '+' : '') + this.fmt(d) + ' ' + this.product(r).satuan_dasar;
                },
                melebihi(r) { return this.mode === 'kurangi' && this.hasil(r) < 0; },

                onProduct(r) { r.counts = {}; },
                addRow() { this.rows.push({ key: ++this.seq, product_id: '', counts: {} }); },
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
            <div class="font-semibold">Koreksi belum bisa disimpan:</div>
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
            <p class="mt-1 text-sm text-slate-500">Tambahkan produk dulu di menu Produk.</p>
        </div>
    @else
        <div class="mx-auto max-w-4xl space-y-4">
            <form method="POST" action="{{ route('stock.adjust') }}"
                  x-data="opnameForm({{ Js::from($products) }}, {{ Js::from(old('items')) }}, {{ Js::from(old('alasan')) }}, {{ Js::from(old('mode')) }})"
                  @submit="if (!confirm(mode === 'kurangi' ? 'Stok akan dikurangi sesuai jumlah yang kamu isi. Lanjutkan?' : 'Stok akan diganti sesuai hasil hitungmu. Lanjutkan?')) { $event.preventDefault(); }"
                  class="space-y-4">
                @csrf
                <input type="hidden" name="mode" :value="mode">

                {{-- Pilih mode --}}
                <div class="grid gap-3 sm:grid-cols-2">
                    <button type="button" @click="setMode('sisa')"
                            :class="mode === 'sisa' ? 'border-emerald-500 bg-emerald-50 ring-2 ring-emerald-500/20' : 'border-slate-200 bg-white hover:bg-slate-50'"
                            class="rounded-2xl border p-4 text-left shadow-sm transition">
                        <div class="font-semibold text-slate-900">Input sisa stok</div>
                        <div class="mt-1 text-sm text-slate-600">Isi hasil hitung di rak. Stok sistem <b>diganti</b> dengan angka itu.</div>
                    </button>
                    <button type="button" @click="setMode('kurangi')"
                            :class="mode === 'kurangi' ? 'border-emerald-500 bg-emerald-50 ring-2 ring-emerald-500/20' : 'border-slate-200 bg-white hover:bg-slate-50'"
                            class="rounded-2xl border p-4 text-left shadow-sm transition">
                        <div class="font-semibold text-slate-900">Kurangi stok</div>
                        <div class="mt-1 text-sm text-slate-600">Isi jumlah yang diambil atau dibuang (mis. 3 bungkus). Stok <b>berkurang</b> sebanyak itu.</div>
                    </button>
                </div>

                <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div>
                        <h2 class="font-semibold text-slate-900" x-text="mode === 'kurangi' ? 'Barang yang dikurangi' : 'Barang yang dihitung'"></h2>
                        <p class="mt-1 text-sm text-slate-500"
                           x-text="mode === 'kurangi'
                               ? 'Isi jumlah per satuan. Contoh: mengambil 1 slop dan 3 bungkus, isi slop 1 dan bungkus 3.'
                               : 'Isi jumlah per satuan. Contoh: ada 2 slop dan 3 bungkus di rak, isi slop 2 dan bungkus 3. Isi 0 kalau habis.'"></p>
                    </div>

                    <template x-for="(r, i) in rows" :key="r.key">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <div>
                                <label class="{{ $label }}">Produk</label>
                                <select :name="`items[${i}][product_id]`" x-model="r.product_id" @change="onProduct(r)" required class="{{ $input }}">
                                    <option value="">Pilih produk…</option>
                                    <template x-for="p in products" :key="p.id">
                                        <option :value="p.id" :selected="String(p.id) === String(r.product_id)" x-text="p.nama"></option>
                                    </template>
                                </select>
                            </div>

                            <div x-show="product(r)" class="mt-3">
                                <div class="mb-1 text-sm font-medium text-slate-700"
                                     x-text="mode === 'kurangi' ? 'Jumlah yang dikurangi' : 'Hasil hitung di rak'"></div>
                                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                    <template x-for="u in unitsOf(r)" :key="u.id">
                                        <div>
                                            <div class="mb-1 text-xs text-slate-600"
                                                 x-text="u.nama + (u.isi > 1 ? ' (isi ' + fmt(u.isi) + ')' : '')"></div>
                                            <input type="number" step="any" min="0" inputmode="decimal" placeholder="0"
                                                   :name="`items[${i}][counts][${u.id}]`" x-model.number="r.counts[u.id]"
                                                   class="{{ $input }}">
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <template x-if="product(r) && terisi(r)">
                                <div class="mt-3 rounded-xl px-3 py-2 text-sm"
                                     :class="melebihi(r) ? 'bg-red-50 text-red-700' : (diff(r) === 0 ? 'bg-slate-100 text-slate-700' : (diff(r) > 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'))">
                                    <template x-if="mode === 'kurangi'">
                                        <span>
                                            Stok sistem <b x-text="fmt(product(r).stok) + ' ' + product(r).satuan_dasar"></b>
                                            − dikurangi <b x-text="fmt(total(r)) + ' ' + product(r).satuan_dasar"></b>
                                            → sisa <b x-text="fmt(hasil(r)) + ' ' + product(r).satuan_dasar"></b>
                                        </span>
                                    </template>
                                    <template x-if="mode === 'sisa'">
                                        <span>
                                            Stok sistem <b x-text="fmt(product(r).stok) + ' ' + product(r).satuan_dasar"></b>
                                            → hasil hitung <b x-text="fmt(hasil(r)) + ' ' + product(r).satuan_dasar"></b>
                                            · <b x-text="diffText(r)"></b>
                                        </span>
                                    </template>
                                    <div x-show="melebihi(r)" class="mt-1 font-medium">
                                        Melebihi stok sistem, tidak bisa disimpan. Kalau stok sistem memang salah, pakai mode Input sisa stok.
                                    </div>
                                </div>
                            </template>

                            <div class="mt-2 text-right">
                                <button type="button" x-show="rows.length > 1" @click="removeRow(i)"
                                        class="rounded-lg px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50">Hapus baris</button>
                            </div>
                        </div>
                    </template>

                    <button type="button" @click="addRow()"
                            class="inline-flex items-center gap-2 rounded-xl border border-dashed border-emerald-300 px-4 py-2.5 text-sm font-medium text-emerald-700 hover:bg-emerald-50">
                        + Tambah produk
                    </button>

                    <div>
                        <label for="alasan" class="{{ $label }}">Alasan</label>
                        <input id="alasan" name="alasan" type="text" x-model="alasan" maxlength="200" required class="{{ $input }}">
                        <div class="mt-2 flex flex-wrap gap-2">
                            <template x-for="a in alasanCepat" :key="a">
                                <button type="button" @click="alasan = a"
                                        class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200" x-text="a"></button>
                            </template>
                        </div>
                    </div>
                </section>

                <div class="sticky bottom-0 -mx-4 flex items-center justify-end border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border">
                    <button type="submit"
                            class="rounded-xl bg-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700"
                            x-text="mode === 'kurangi' ? 'Kurangi stok' : 'Simpan koreksi'"></button>
                </div>
            </form>

            {{-- Riwayat koreksi --}}
            <section>
                <h2 class="mb-3 font-semibold text-slate-900">Koreksi terakhir</h2>
                <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Waktu</th>
                                <th class="px-4 py-3">Produk</th>
                                <th class="px-4 py-3">Selisih</th>
                                <th class="px-4 py-3">Stok setelah</th>
                                <th class="px-4 py-3">Oleh</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($koreksi as $m)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-slate-900">{{ $m->product->nama }}</div>
                                        @if ($m->catatan)
                                            <div class="text-xs text-slate-500">{{ $m->catatan }}</div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-semibold {{ (float) $m->qty >= 0 ? 'text-emerald-700' : 'text-red-600' }}">
                                        {{ (float) $m->qty >= 0 ? '+' : '' }}{{ $fmt($m->qty) }} {{ $m->product->satuan_dasar }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $fmt($m->stok_sesudah) }} {{ $m->product->satuan_dasar }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $m->user?->name ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada koreksi stok.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @endif
</x-app-layout>