@php
    $input = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15';
    $label = 'block text-sm font-medium text-slate-700';

    $initialItems = old('items')
        ? array_values(array_map(fn ($row) => [
            'product_id' => (int) ($row['product_id'] ?? 0),
            'satuan' => (string) ($row['satuan'] ?? ''),
            'isi' => (float) ($row['isi'] ?? 1),
            'jumlah' => (float) ($row['jumlah'] ?? 1),
            'harga' => (float) ($row['harga'] ?? 0),
            'grosir' => (bool) ($row['grosir'] ?? false),
        ], old('items')))
        : $sale->items->map(fn ($it) => [
            'product_id' => (int) $it->product_id,
            'satuan' => (string) $it->satuan,
            'isi' => (float) $it->isi,
            'jumlah' => (float) $it->jumlah,
            'harga' => (float) $it->harga,
            'grosir' => (bool) $it->grosir,
        ])->values()->all();
@endphp

<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('sales.index', ['dari' => $sale->created_at->toDateString(), 'sampai' => $sale->created_at->toDateString()]) }}"
           class="text-sm font-medium text-blue-800 hover:underline">← Kembali ke riwayat</a>
        <div class="mt-1 flex flex-wrap items-center gap-2.5">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Edit transaksi {{ $sale->invoice }}</h1>
            @if ($sale->status === 'batal')
                <span class="rounded-md bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700">Batal</span>
            @else
                <span class="rounded-md bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Selesai</span>
            @endif
        </div>
        <p class="mt-0.5 text-sm text-slate-500">
            Khusus Super Admin. Perubahan pada transaksi selesai otomatis menyesuaikan stok barang, lot modal (FIFO), dan laporan.
        </p>
    </x-slot>

    @if ($hasActiveInstallments)
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Transaksi kasbon ini sudah memiliki cicilan aktif. Batalkan pembayaran cicilannya terlebih dahulu di halaman pelanggan sebelum menyimpan perubahan.
        </div>
    @endif

    @if ($sale->status === 'batal')
        <div class="mb-5 rounded-xl border border-slate-300 bg-slate-100 px-4 py-3 text-sm text-slate-700">
            Transaksi ini berstatus <strong>Batal</strong> (stok sudah dikembalikan saat pembatalan). Perubahan di sini hanya memperbarui catatan log tanpa mengubah stok.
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

    <form method="POST" action="{{ route('sales.update', $sale) }}"
          x-data="editSale({{ Js::from($products) }}, {{ Js::from($initialItems) }}, {{ Js::from(old('metode_bayar', $sale->metode_bayar)) }}, {{ Js::from((float) old('bayar', $sale->bayar)) }})"
          class="space-y-5">
        @csrf
        @method('PUT')

        {{-- Info transaksi --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h2 class="text-base font-semibold text-slate-900">Informasi transaksi</h2>

            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label for="created_at" class="{{ $label }}">Tanggal &amp; waktu</label>
                    <input id="created_at" name="created_at" type="datetime-local" required
                           value="{{ old('created_at', $sale->created_at->format('Y-m-d\TH:i')) }}"
                           class="{{ $input }}">
                </div>

                <div>
                    <label for="metode_bayar" class="{{ $label }}">Metode bayar</label>
                    <select id="metode_bayar" name="metode_bayar" x-model="metode" class="{{ $input }}">
                        <option value="tunai">Tunai</option>
                        <option value="qris">QRIS</option>
                        <option value="transfer">Transfer</option>
                        <option value="kasbon">Kasbon</option>
                    </select>
                </div>

                <div x-show="metode === 'tunai' || metode === 'kasbon'">
                    <label for="bayar" class="{{ $label }}" x-text="metode === 'kasbon' ? 'Uang muka (Rp)' : 'Uang bayar (Rp)'"></label>
                    <input id="bayar" name="bayar" type="number" step="1" min="0" x-model.number="bayar" class="{{ $input }}">
                </div>

                <div x-show="metode === 'kasbon'">
                    <label for="customer_id" class="{{ $label }}">Pelanggan (kasbon)</label>
                    <select id="customer_id" name="customer_id" class="{{ $input }}" :required="metode === 'kasbon'">
                        <option value="">-- Pilih pelanggan --</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected((int) old('customer_id', $sale->customer_id) === $c->id)>
                                {{ $c->kode ? $c->kode . ' · ' : '' }}{{ $c->nama }}{{ $c->telepon ? ' (' . $c->telepon . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-4">
                <label for="catatan" class="{{ $label }}">Catatan (opsional)</label>
                <input id="catatan" name="catatan" type="text" maxlength="255"
                       value="{{ old('catatan', $sale->catatan) }}"
                       placeholder="mis. Koreksi harga / jumlah"
                       class="{{ $input }}">
            </div>
        </section>

        {{-- Daftar barang --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Daftar barang</h2>
                    <p class="text-xs text-slate-500">Ubah jumlah, satuan, harga jual, atau tambah/hapus baris barang.</p>
                </div>
                <button type="button" @click="addRow()"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-blue-50 px-3.5 py-2 text-sm font-semibold text-blue-800 transition hover:bg-blue-100">
                    + Tambah barang
                </button>
            </div>

            <div class="mt-4 space-y-3">
                <template x-for="(row, idx) in rows" :key="row._key">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                        <div class="grid gap-3 sm:grid-cols-12">
                            <div class="sm:col-span-4">
                                <label class="block text-xs font-medium text-slate-600">Produk</label>
                                <select :name="`items[${idx}][product_id]`"
                                        x-model.number="row.product_id"
                                        @change="onProductChange(row)"
                                        required
                                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    <option value="">-- Pilih produk --</option>
                                    <template x-for="p in products" :key="p.id">
                                        <option :value="p.id" x-text="p.aktif ? p.nama : `${p.nama} (nonaktif)`"></option>
                                    </template>
                                </select>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-slate-600">Satuan</label>
                                <select @change="onUnitChange(row, $event.target.value)"
                                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    <template x-for="u in unitsFor(row)" :key="u.nama">
                                        <option :value="u.nama" :selected="u.nama === row.satuan" x-text="u.isi > 1 ? `${u.nama} (${u.isi})` : u.nama"></option>
                                    </template>
                                </select>
                                <input type="hidden" :name="`items[${idx}][satuan]`" :value="row.satuan">
                                <input type="hidden" :name="`items[${idx}][isi]`" :value="row.isi">
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-slate-600">Jumlah</label>
                                <input type="number" step="0.001" min="0.001" required
                                       :name="`items[${idx}][jumlah]`"
                                       x-model.number="row.jumlah"
                                       class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-slate-600">Harga satuan (Rp)</label>
                                <input type="number" step="1" min="0" required
                                       :name="`items[${idx}][harga]`"
                                       x-model.number="row.harga"
                                       class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            </div>

                            <div class="flex flex-col justify-between sm:col-span-2">
                                <div class="text-right">
                                    <div class="text-xs text-slate-500">Subtotal</div>
                                    <div class="mt-1 font-bold text-slate-900" x-text="rp(Math.round((Number(row.jumlah) || 0) * (Number(row.harga) || 0)))"></div>
                                </div>
                                <div class="mt-2 flex items-center justify-end gap-3">
                                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-600">
                                        <input type="hidden" :name="`items[${idx}][grosir]`" value="0">
                                        <input type="checkbox" :name="`items[${idx}][grosir]`" value="1" x-model="row.grosir"
                                               class="rounded border-slate-300 text-blue-800 focus:ring-blue-700">
                                        Grosir
                                    </label>
                                    <button type="button" @click="removeRow(idx)" :disabled="rows.length <= 1"
                                            class="text-xs font-semibold text-red-600 hover:underline disabled:cursor-not-allowed disabled:opacity-40">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </section>

        {{-- Ringkasan & simpan --}}
        <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="space-y-1 text-sm">
                <div class="flex items-center gap-3">
                    <span class="text-slate-500">Total baru:</span>
                    <span class="text-xl font-bold text-slate-900" x-text="rp(total)"></span>
                </div>
                <div x-show="metode === 'tunai'" class="text-xs text-slate-600">
                    Kembalian: <span class="font-semibold" :class="bayar < total ? 'text-red-600' : 'text-emerald-700'" x-text="bayar < total ? 'Kurang ' + rp(total - bayar) : rp(bayar - total)"></span>
                </div>
                <div x-show="metode === 'kasbon'" class="text-xs text-slate-600">
                    Sisa utang (piutang): <span class="font-semibold" :class="bayar >= total ? 'text-red-600' : 'text-amber-700'" x-text="bayar >= total ? 'Uang muka harus < total' : rp(total - bayar)"></span>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <a href="{{ route('sales.index', ['dari' => $sale->created_at->toDateString(), 'sampai' => $sale->created_at->toDateString()]) }}"
                   class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100">Batal</a>
                <button type="submit" @disabled($hasActiveInstallments)
                        class="rounded-xl bg-blue-800 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900 disabled:cursor-not-allowed disabled:opacity-50">
                    Simpan perubahan
                </button>
            </div>
        </section>
    </form>

    <script>
        function editSale(products, initialItems, initialMetode, initialBayar) {
            let seq = 1;
            const makeRow = (it = {}) => ({
                _key: seq++,
                product_id: Number(it.product_id || (products[0]?.id ?? 0)),
                satuan: it.satuan ?? (products[0]?.units?.[0]?.nama ?? ''),
                isi: Number(it.isi ?? (products[0]?.units?.[0]?.isi ?? 1)),
                jumlah: Number(it.jumlah ?? 1),
                harga: Number(it.harga ?? (products[0]?.units?.[0]?.harga ?? 0)),
                grosir: Boolean(it.grosir),
            });

            return {
                products,
                metode: initialMetode || 'tunai',
                bayar: Number(initialBayar || 0),
                rows: initialItems.length ? initialItems.map(makeRow) : [makeRow()],

                get total() {
                    return this.rows.reduce((sum, r) => sum + Math.round((Number(r.jumlah) || 0) * (Number(r.harga) || 0)), 0);
                },

                rp(n) {
                    return 'Rp' + Math.round(Number(n) || 0).toLocaleString('id-ID');
                },

                productById(id) {
                    return this.products.find(p => p.id === Number(id)) || null;
                },

                unitsFor(row) {
                    const p = this.productById(row.product_id);
                    const list = p ? [...p.units] : [];
                    if (row.satuan && !list.some(u => u.nama === row.satuan)) {
                        list.unshift({ nama: row.satuan, isi: row.isi || 1, harga: row.harga || 0, harga_grosir: null });
                    }
                    return list;
                },

                onProductChange(row) {
                    const p = this.productById(row.product_id);
                    const u = p?.units?.[0];
                    if (u) {
                        row.satuan = u.nama;
                        row.isi = Number(u.isi);
                        row.harga = row.grosir && u.harga_grosir !== null ? Number(u.harga_grosir) : Number(u.harga);
                    }
                },

                onUnitChange(row, unitName) {
                    const u = this.unitsFor(row).find(item => item.nama === unitName);
                    if (u) {
                        row.satuan = u.nama;
                        row.isi = Number(u.isi);
                        row.harga = row.grosir && u.harga_grosir !== null ? Number(u.harga_grosir) : Number(u.harga);
                    }
                },

                addRow() {
                    this.rows.push(makeRow());
                },

                removeRow(idx) {
                    if (this.rows.length > 1) {
                        this.rows.splice(idx, 1);
                    }
                },
            };
        }
    </script>
</x-app-layout>
