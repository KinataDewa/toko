@php
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Kasir</h1>
        <p class="text-sm text-slate-500">Cari barang atau scan barcode, pilih satuan, lalu bayar.</p>
    </x-slot>

    <script>
        function kasir(products, oldItems, oldMetode, oldBayar) {
            return {
                products: products,
                q: '',
                kat: 'semua',
                cats: [
                    { id: 'semua', label: 'Semua' },
                    { id: 'rokok', label: 'Rokok' },
                    { id: 'sembako', label: 'Sembako' },
                ],
                metodes: [
                    { id: 'tunai', label: 'Tunai' },
                    { id: 'qris', label: 'QRIS' },
                    { id: 'transfer', label: 'Transfer' },
                ],
                quick: [20000, 50000, 100000],
                cart: [],
                metode: oldMetode || 'tunai',
                bayar: oldBayar || '',
                busy: false,

                init() {
                    (oldItems || []).forEach(it => {
                        const p = this.products.find(x => x.id == it.product_id);
                        const u = p ? p.units.find(x => x.id == it.unit_id) : null;
                        if (u) { this.cart.push({ pid: p.id, uid: u.id, jumlah: Number(it.jumlah) || 1 }); }
                    });
                    this.$nextTick(() => { if (this.$refs.q) { this.$refs.q.focus(); } });
                },

                // ---------- format ----------
                rp(n) { return 'Rp' + Math.round(Number(n) || 0).toLocaleString('id-ID'); },
                fmt(n) { return (Math.round(Number(n) * 1000) / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 }); },

                // ---------- data ----------
                prod(l) { return this.products.find(p => p.id == l.pid); },
                unitOf(l) { return this.prod(l).units.find(u => u.id == l.uid); },
                hargaSatuan(l) {
                    const u = this.unitOf(l);
                    let h = u.prices[0].harga;
                    u.prices.forEach(p => { if (Number(l.jumlah) >= p.min_qty - 0.0000001) { h = p.harga; } });
                    return h;
                },
                subtotal(l) { return Math.round(this.hargaSatuan(l) * Number(l.jumlah || 0)); },
                pakai(pid) {
                    return this.cart
                        .filter(x => x.pid == pid)
                        .reduce((a, x) => a + Number(x.jumlah || 0) * this.unitOf(x).isi, 0);
                },
                kurang(l) { return this.pakai(l.pid) > this.prod(l).stok + 0.0001; },
                from(p) {
                    const u = p.units[0];
                    return this.rp(u.prices[0].harga) + ' / ' + u.nama;
                },

                get total() { return this.cart.reduce((a, l) => a + this.subtotal(l), 0); },
                get kembalian() { return (Number(this.bayar) || 0) - this.total; },
                get canPay() {
                    if (this.cart.length === 0) { return false; }
                    if (this.cart.some(l => !(Number(l.jumlah) > 0))) { return false; }
                    if (this.metode === 'tunai') { return (Number(this.bayar) || 0) >= this.total; }
                    return true;
                },
                get filtered() {
                    const s = this.q.trim().toLowerCase();
                    return this.products
                        .filter(p => (this.kat === 'semua' || p.kategori === this.kat)
                            && (!s || p.nama.toLowerCase().includes(s) || (p.barcode && String(p.barcode).toLowerCase().includes(s))))
                        .slice(0, 36);
                },

                // ---------- aksi ----------
                onEnter() {
                    const s = this.q.trim().toLowerCase();
                    if (!s) { return; }
                    let p = this.products.find(x => x.barcode && String(x.barcode).toLowerCase() === s);
                    if (!p && this.filtered.length > 0) { p = this.filtered[0]; }
                    if (p) { this.add(p); this.q = ''; }
                },
                add(p) {
                    const u = p.units[0]; // satuan terkecil (bungkus/pcs/kg)
                    const l = this.cart.find(x => x.pid == p.id && x.uid == u.id);
                    if (l) { l.jumlah = Number(l.jumlah || 0) + 1; }
                    else { this.cart.unshift({ pid: p.id, uid: u.id, jumlah: 1 }); }
                },
                setUnit(i, u) {
                    const l = this.cart[i];
                    const other = this.cart.findIndex((x, j) => j !== i && x.pid == l.pid && x.uid == u.id);
                    if (other >= 0) {
                        this.cart[other].jumlah = Number(this.cart[other].jumlah || 0) + Number(l.jumlah || 0);
                        this.cart.splice(i, 1);
                    } else {
                        l.uid = u.id;
                    }
                },
                step(l) { return this.prod(l).boleh_desimal ? 0.5 : 1; },
                inc(i) {
                    const l = this.cart[i];
                    l.jumlah = Math.round((Number(l.jumlah || 0) + this.step(l)) * 1000) / 1000;
                },
                dec(i) {
                    const l = this.cart[i];
                    const n = Math.round((Number(l.jumlah || 0) - this.step(l)) * 1000) / 1000;
                    if (n <= 0) { this.cart.splice(i, 1); } else { l.jumlah = n; }
                },
                remove(i) { this.cart.splice(i, 1); },
                clearCart() { if (confirm('Kosongkan keranjang?')) { this.cart = []; this.bayar = ''; } },
            };
        }
    </script>

    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <div class="font-semibold">Transaksi belum bisa disimpan:</div>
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
            <p class="mt-1 text-sm text-slate-500">Minta pemilik menambahkan produk dulu di menu Produk.</p>
        </div>
    @else
        <div x-data="kasir({{ Js::from($products) }}, {{ Js::from(old('items')) }}, {{ Js::from(old('metode_bayar')) }}, {{ Js::from(old('bayar')) }})"
             class="pb-24 lg:pb-0">
            <div class="grid gap-4 lg:grid-cols-5">

                {{-- ===== Kiri: cari & pilih barang ===== --}}
                <div class="space-y-4 lg:col-span-3">
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M21 21l-4.3-4.3"/></svg>
                        <input type="text" x-ref="q" x-model="q" @keydown.enter.prevent="onEnter()"
                               autocomplete="off" placeholder="Cari nama atau scan barcode, lalu Enter"
                               class="{{ $input }} py-3 pl-10 text-base">
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <template x-for="c in cats" :key="c.id">
                            <button type="button" @click="kat = c.id"
                                    :class="kat === c.id ? 'bg-slate-800 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-300 hover:bg-slate-50'"
                                    class="rounded-full px-4 py-1.5 text-sm font-medium transition" x-text="c.label"></button>
                        </template>
                    </div>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <template x-for="p in filtered" :key="p.id">
                            <button type="button" @click="add(p)"
                                    class="flex flex-col rounded-2xl border border-slate-200 bg-white p-3 text-left shadow-sm transition hover:border-emerald-400 hover:shadow active:scale-[0.98]">
                                <span class="line-clamp-2 min-h-[2.5rem] text-sm font-semibold text-slate-900" x-text="p.nama"></span>
                                <span class="mt-2 text-sm font-medium text-emerald-700" x-text="from(p)"></span>
                                <span class="mt-1 flex items-center justify-between text-xs">
                                    <span :class="p.kategori === 'rokok' ? 'bg-amber-100 text-amber-700' : 'bg-sky-100 text-sky-700'"
                                          class="rounded px-1.5 py-0.5 font-medium capitalize" x-text="p.kategori"></span>
                                    <span :class="p.stok <= 0 ? 'text-red-600 font-semibold' : 'text-slate-500'"
                                          x-text="'Stok ' + fmt(p.stok)"></span>
                                </span>
                            </button>
                        </template>
                    </div>

                    <div x-show="filtered.length === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
                        Tidak ada barang yang cocok.
                    </div>
                    <p class="text-xs text-slate-400">Tekan Enter untuk menambah hasil pertama (atau barang hasil scan barcode). Mengetuk barang yang sama menambah jumlahnya.</p>
                </div>

                {{-- ===== Kanan: keranjang & pembayaran ===== --}}
                <form id="keranjang" method="POST" action="{{ route('sales.store') }}" @submit="busy = true"
                      class="lg:col-span-2 lg:sticky lg:top-20 lg:self-start">
                    @csrf
                    <input type="hidden" name="metode_bayar" :value="metode">

                    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                            <h2 class="font-semibold text-slate-900">Keranjang</h2>
                            <button type="button" x-show="cart.length > 0" @click="clearCart()"
                                    class="text-xs font-medium text-red-600 hover:underline">Kosongkan</button>
                        </div>

                        <div class="max-h-[45vh] space-y-3 overflow-y-auto p-4">
                            <div x-show="cart.length === 0" class="py-8 text-center text-sm text-slate-400">
                                Belum ada barang. Pilih barang di sebelah kiri.
                            </div>

                            <template x-for="(l, i) in cart" :key="l.pid + '-' + l.uid">
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <input type="hidden" :name="`items[${i}][product_id]`" :value="l.pid">
                                    <input type="hidden" :name="`items[${i}][unit_id]`" :value="l.uid">

                                    <div class="flex items-start justify-between gap-2">
                                        <div class="text-sm font-semibold text-slate-900" x-text="prod(l).nama"></div>
                                        <button type="button" @click="remove(i)" class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Hapus barang">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                        </button>
                                    </div>

                                    {{-- Pilih satuan --}}
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        <template x-for="u in prod(l).units" :key="u.id">
                                            <button type="button" @click="setUnit(i, u)"
                                                    :class="l.uid == u.id ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-100'"
                                                    class="rounded-lg px-3 py-1.5 text-xs font-medium transition">
                                                <span x-text="u.nama.charAt(0).toUpperCase() + u.nama.slice(1)"></span>
                                                <span x-show="u.isi > 1" class="opacity-70" x-text="'(' + fmt(u.isi) + ')'"></span>
                                            </button>
                                        </template>
                                    </div>

                                    <div class="mt-3 flex items-center justify-between gap-2">
                                        <div class="inline-flex items-center overflow-hidden rounded-lg bg-white ring-1 ring-slate-300">
                                            <button type="button" @click="dec(i)" class="px-3 py-1.5 text-slate-600 hover:bg-slate-100">−</button>
                                            <input type="number" step="any" min="0" inputmode="decimal"
                                                   :name="`items[${i}][jumlah]`" x-model.number="l.jumlah" @keydown.enter.prevent
                                                   class="w-16 border-0 py-1.5 text-center text-sm focus:ring-0">
                                            <button type="button" @click="inc(i)" class="px-3 py-1.5 text-slate-600 hover:bg-slate-100">+</button>
                                        </div>
                                        <div class="text-right">
                                            <div class="text-xs text-slate-500" x-text="rp(hargaSatuan(l)) + ' / ' + unitOf(l).nama"></div>
                                            <div class="text-sm font-semibold text-slate-900" x-text="rp(subtotal(l))"></div>
                                        </div>
                                    </div>

                                    <div x-show="unitOf(l).isi > 1 && Number(l.jumlah) > 0" class="mt-1 text-xs text-slate-500"
                                         x-text="'= ' + fmt(Number(l.jumlah) * unitOf(l).isi) + ' ' + prod(l).satuan_dasar"></div>

                                    <div x-show="kurang(l)" class="mt-2 rounded-lg bg-amber-50 px-2 py-1 text-xs text-amber-800"
                                         x-text="'Stok sistem tidak cukup (sisa ' + fmt(prod(l).stok) + ' ' + prod(l).satuan_dasar + '). Tetap bisa dijual.'"></div>
                                </div>
                            </template>
                        </div>

                        {{-- Pembayaran --}}
                        <div class="space-y-4 border-t border-slate-100 p-4">
                            <div class="flex items-baseline justify-between">
                                <span class="text-sm text-slate-500">Total</span>
                                <span class="text-3xl font-bold tracking-tight text-slate-900" x-text="rp(total)"></span>
                            </div>

                            <div class="grid grid-cols-3 gap-2">
                                <template x-for="m in metodes" :key="m.id">
                                    <button type="button" @click="metode = m.id"
                                            :class="metode === m.id ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50'"
                                            class="rounded-xl py-2 text-sm font-medium transition" x-text="m.label"></button>
                                </template>
                            </div>

                            <div x-show="metode === 'tunai'" class="space-y-3">
                                <div>
                                    <label class="mb-1 block text-sm font-medium text-slate-700" for="bayar">Uang bayar (Rp)</label>
                                    <input id="bayar" type="number" step="any" min="0" inputmode="numeric"
                                           name="bayar" x-model.number="bayar" :disabled="metode !== 'tunai'"
                                           class="{{ $input }} text-lg">
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" @click="bayar = total" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">Uang pas</button>
                                    <template x-for="n in quick" :key="n">
                                        <button type="button" @click="bayar = n" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200"
                                                x-text="rp(n)"></button>
                                    </template>
                                </div>
                                <div class="flex items-baseline justify-between rounded-xl px-3 py-2"
                                     :class="(Number(bayar) || 0) >= total ? 'bg-emerald-50' : 'bg-red-50'">
                                    <span class="text-sm" :class="(Number(bayar) || 0) >= total ? 'text-emerald-800' : 'text-red-700'"
                                          x-text="(Number(bayar) || 0) >= total ? 'Kembalian' : 'Kurang'"></span>
                                    <span class="text-xl font-bold" :class="(Number(bayar) || 0) >= total ? 'text-emerald-700' : 'text-red-600'"
                                          x-text="rp(Math.abs(kembalian))"></span>
                                </div>
                            </div>

                            <p x-show="metode !== 'tunai'" class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                Pastikan pembayaran sudah masuk (cek notifikasi QRIS / transfer) sebelum menekan Bayar.
                            </p>

                            <button type="submit" :disabled="!canPay || busy"
                                    class="w-full rounded-xl bg-emerald-600 py-3 text-base font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                                Bayar &amp; cetak struk
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            {{-- Bar total di HP --}}
            <div x-cloak x-show="cart.length > 0"
                 class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur lg:hidden">
                <a href="#keranjang" class="flex items-center justify-between rounded-xl bg-emerald-600 px-4 py-3 text-white shadow-sm">
                    <span class="text-sm" x-text="cart.length + ' barang · lihat keranjang'"></span>
                    <span class="font-semibold" x-text="rp(total)"></span>
                </a>
            </div>
        </div>
    @endif
</x-app-layout>