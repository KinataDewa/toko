@php
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15';
@endphp

<x-app-layout>
    {{-- Tata letak kasir di tablet dan laptop: menempel dari bawah bilah atas (4rem) sampai dasar layar, di kanan menu kiri --}}
    <style>
        .ks-foot > * + * { margin-top: 0.625rem; }
        .ks-left, .ks-cart .overflow-y-auto { scrollbar-width: none; -ms-overflow-style: none; }
        .ks-left::-webkit-scrollbar, .ks-cart .overflow-y-auto::-webkit-scrollbar { display: none; }
        .ks-grid { grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); }

        @media (min-width: 768px) {
            .ks-mobile-only { display: none !important; }
            .ks-shell { position: fixed; top: 4rem; left: var(--side-w, 0px); right: 0; bottom: 0; display: flex; overflow: hidden; background: #f8fafc; transition: left .2s ease; }
            .ks-left { flex: 1 1 0%; min-width: 0; overflow-y: auto; padding: 0 1.25rem 1.25rem; }
            .ks-alert { padding-top: 1rem; }
            .ks-bar { margin-left: -1.25rem; margin-right: -1.25rem; padding: 1rem 1.25rem 0.75rem; }
            .ks-cart { position: static; display: flex; flex-direction: column; width: 21rem; flex-shrink: 0; border-left: 1px solid #e2e8f0; background: #fff; }
        }
        @media (min-width: 1024px) {
            .ks-shell { --side-w: 16rem; }
        }
        @media (min-width: 1280px) {
            .ks-left { padding: 0 1.5rem 1.5rem; }
            .ks-bar { margin-left: -1.5rem; margin-right: -1.5rem; padding: 1rem 1.5rem 0.75rem; }
            .ks-cart { width: 24rem; }
        }
        @media (min-width: 1600px) {
            .ks-cart { width: 26rem; }
        }

        /* layar sentuh: tombol di keranjang lebih besar, tulisan kolom angka tidak memicu zoom */
        @media (pointer: coarse) and (min-width: 768px) and (min-height: 760px) {
            .ks-foot button, .ks-foot input { min-height: 2.75rem; }
            .ks-foot input { font-size: 1rem; }
        }
    </style>

    <script>
        function kasir(products, oldItems, oldMetode, oldBayar, urls, customers, oldCust) {
            return {
                products: products,
                urls: urls,
                customers: customers || [],
                cat: 'semua',
                q: '',
                cart: [],
                seq: 0,
                groMode: false,
                metode: oldMetode || 'tunai',
                bayar: oldBayar || '',
                cartOpen: false,
                msg: '',
                msgType: 'ok',
                msgTimer: null,
                m: { open: false, p: null, unitId: null, qty: 1, gro: false, editKey: null },

                // pesanan tersimpan
                held: [],
                heldOpen: false,
                heldBusy: false,
                heldId: null,
                hold: { open: false, label: '' },

                // kasbon
                cust: null,
                custOpen: false,
                custQ: '',
                custTelp: '',

                init() {
                    (oldItems || []).forEach(o => {
                        const p = this.byId(o.product_id);
                        if (!p) { return; }
                        this.cart.push({
                            key: ++this.seq,
                            product_id: p.id,
                            unit_id: Number(o.unit_id),
                            qty: Number(o.jumlah) || 1,
                            gro: !!Number(o.grosir),
                        });
                    });
                    this.mergeDup();

                    // pulihkan pelanggan kasbon kalau halaman kembali karena ada kesalahan isian
                    if (oldCust && oldCust.customer_id) {
                        const c = this.customers.find(x => String(x.id) === String(oldCust.customer_id));
                        if (c) { this.cust = Object.assign({}, c, { baru: false }); }
                    } else if (oldCust && oldCust.customer_nama) {
                        this.cust = { id: null, nama: oldCust.customer_nama, telepon: oldCust.customer_telp || '', limit: null, utang: 0, baru: true };
                    }

                    // keranjang kosong = tidak lagi terhubung ke pesanan tersimpan mana pun
                    this.$watch('cart.length', n => { if (n === 0) { this.heldId = null; } });
                    this.loadHeld();
                    this.$nextTick(() => this.focusSearch());
                },

                // ---------- format ----------
                rp(n) { return 'Rp' + Math.round(Number(n) || 0).toLocaleString('id-ID'); },
                fmt(n) { return (Math.round(Number(n) * 1000) / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 }); },
                cap(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : ''; },
                flash(text, type) {
                    this.msg = text;
                    this.msgType = type || 'ok';
                    clearTimeout(this.msgTimer);
                    this.msgTimer = setTimeout(() => { this.msg = ''; }, 3000);
                },
                focusSearch() { if (this.$refs.search) { this.$refs.search.focus(); } },

                // ---------- produk ----------
                byId(id) { return this.products.find(p => String(p.id) === String(id)); },
                unitOf(p, id) { return p.units.find(u => String(u.id) === String(id)); },
                hasGrosir(p) { return p.units.some(u => u.harga_grosir !== null); },
                priceLabel(p) {
                    const n = p.units.reduce((a, u) => a + u.prices.length, 0);
                    return n === 1 ? this.rp(p.units[0].prices[0].harga) : n + ' harga';
                },
                tierText(u) {
                    if (u.prices.length < 2) { return ''; }
                    return u.prices.map(t => this.fmt(t.min_qty) + '+ ' + this.rp(t.harga)).join('  ·  ');
                },
                priceOf(u, qty, gro) {
                    if (gro && u.harga_grosir !== null) {
                        let g = u.grosir[0].harga;
                        u.grosir.forEach(t => { if (Number(qty) + 0.0000001 >= t.min_qty) { g = t.harga; } });
                        return g;
                    }                    let h = u.prices[0].harga;
                    u.prices.forEach(t => { if (Number(qty) + 0.0000001 >= t.min_qty) { h = t.harga; } });
                    return h;
                },
                get list() {
                    const s = this.q.trim().toLowerCase();
                    return this.products.filter(p =>
                        (this.cat === 'semua' || p.kategori === this.cat) &&
                        (!s || p.nama.toLowerCase().includes(s) || (p.barcode && String(p.barcode).includes(s)))
                    );
                },

                // ---------- scanner / enter ----------
                // cari produk dari barcode, lalu langsung buka popupnya
                openByCode(code) {
                    const p = this.products.find(x => x.barcode && String(x.barcode) === code);
                    if (!p) { return false; }
                    this.openPick(p);
                    return true;
                },
                scan() {
                    const code = this.q.trim();
                    if (!code) { return; }
                    if (this.openByCode(code)) { this.q = ''; return; }
                    if (this.list.length === 1) { this.openPick(this.list[0]); return; }
                    if (/^\d{6,}$/.test(code)) {
                        this.flash('Barcode ' + code + ' belum terdaftar', 'err');
                        this.q = '';
                    }
                },

                // ---------- keranjang ----------
                view(l) {
                    const p = this.byId(l.product_id);
                    const u = this.unitOf(p, l.unit_id);
                    const gro = !!l.gro && u.harga_grosir !== null;
                    const harga = this.priceOf(u, l.qty, gro);
                    return { p: p, u: u, gro: gro, harga: harga, sub: Math.round(harga * l.qty) };
                },
                get total() { return this.cart.reduce((a, l) => a + this.view(l).sub, 0); },
                get jumlahBarang() { return this.cart.length; },
                stokKurang(l) {
                    const p = this.byId(l.product_id);
                    const dipakai = this.cart
                        .filter(x => String(x.product_id) === String(l.product_id))
                        .reduce((a, x) => a + x.qty * this.unitOf(p, x.unit_id).isi, 0);
                    return dipakai > p.stok + 0.000001;
                },
                addLine(p, u, qty, gro) {
                    const g = !!gro && u.harga_grosir !== null;
                    const ada = this.cart.find(l => String(l.product_id) === String(p.id) && String(l.unit_id) === String(u.id) && !!l.gro === g);
                    if (ada) { ada.qty = Math.round((ada.qty + qty) * 1000) / 1000; }
                    else { this.cart.push({ key: ++this.seq, product_id: p.id, unit_id: u.id, qty: qty, gro: g }); }
                },
                mergeDup() {
                    const out = [];
                    this.cart.forEach(l => {
                        const g = !!l.gro;
                        const ada = out.find(x => String(x.product_id) === String(l.product_id) && String(x.unit_id) === String(l.unit_id) && !!x.gro === g);
                        if (ada) { ada.qty = Math.round((ada.qty + l.qty) * 1000) / 1000; }
                        else { out.push(l); }
                    });
                    this.cart = out;
                },
                removeLine(key) { this.cart = this.cart.filter(l => l.key !== key); },
                clearCart() {
                    if (this.cart.length && confirm('Kosongkan keranjang?')) { this.cart = []; this.cartOpen = false; }
                },
                toggleGro() {
                    this.groMode = !this.groMode;
                    this.cart.forEach(l => {
                        const u = this.unitOf(this.byId(l.product_id), l.unit_id);
                        l.gro = this.groMode && u.harga_grosir !== null;
                    });
                    this.mergeDup();
                },

                // ---------- kasbon ----------
                get custMatches() {
                    const s = this.custQ.trim().toLowerCase();
                    const list = s
                        ? this.customers.filter(c => c.nama.toLowerCase().includes(s) || (c.telepon && String(c.telepon).includes(s)))
                        : this.customers;
                    return list.slice(0, 30);
                },
                get custExact() {
                    const s = this.custQ.trim().toLowerCase();
                    return !!s && this.customers.some(c => c.nama.toLowerCase() === s);
                },
                openCust() {
                    this.custOpen = true;
                    this.custQ = '';
                    this.custTelp = '';
                    setTimeout(() => { if (this.$refs.custSearch) { this.$refs.custSearch.focus(); } }, 60);
                },
                pickCust(c) {
                    this.cust = Object.assign({}, c, { baru: false });
                    this.custOpen = false;
                },
                newCust() {
                    const nama = this.custQ.trim();
                    if (!nama) { return; }
                    this.cust = { id: null, nama: nama, telepon: this.custTelp.trim(), limit: null, utang: 0, baru: true };
                    this.custOpen = false;
                },
                // sisa yang jadi utang pada transaksi ini
                get sisaUtang() { return Math.max(0, this.total - this.bayarNum); },
                get lewatLimit() {
                    return !!this.cust && this.cust.limit !== null && (this.cust.utang + this.sisaUtang) > this.cust.limit + 0.0001;
                },
                get mukaTerlaluBesar() {
                    return this.metode === 'kasbon' && this.cart.length > 0 && this.bayarNum >= this.total - 0.0001;
                },

                // ---------- pesanan tersimpan ----------
                async api(method, url, body) {
                    const tokenEl = this.$root.querySelector('input[name=_token]');
                    const res = await fetch(url, {
                        method: method,
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': tokenEl ? tokenEl.value : '',
                        },
                        body: body ? JSON.stringify(body) : undefined,
                    });
                    if (!res.ok) {
                        let msg = 'Gagal (' + res.status + ')';
                        try { const j = await res.json(); if (j.message) { msg = j.message; } } catch (e) {}
                        throw new Error(msg);
                    }
                    return res.json();
                },
                async loadHeld() {
                    try { this.held = await this.api('GET', this.urls.list); } catch (e) { /* diam saja */ }
                },
                cartPayload() {
                    return this.cart.map(l => {
                        const v = this.view(l);
                        return { product_id: l.product_id, unit_id: l.unit_id, satuan: v.u.nama, jumlah: l.qty, grosir: v.gro ? 1 : 0 };
                    });
                },
                // simpan isi keranjang ke server (dipakai tombol Simpan dan buka-pesanan-lain)
                async stash(label) {
                    await this.api('POST', this.urls.list, {
                        label: label || null,
                        gro_mode: this.groMode ? 1 : 0,
                        items: this.cartPayload(),
                    });
                    // kalau keranjang ini berasal dari pesanan tersimpan, versi lamanya diganti
                    if (this.heldId) {
                        try { await this.api('DELETE', this.urls.list + '/' + this.heldId); } catch (e) {}
                    }
                    this.heldId = null;
                    await this.loadHeld();
                },
                openHold() {
                    if (!this.cart.length) { this.flash('Keranjang masih kosong', 'err'); return; }
                    this.hold = { open: true, label: '' };
                    setTimeout(() => { if (this.$refs.holdLabel) { this.$refs.holdLabel.focus(); } }, 60);
                },
                async saveHold() {
                    if (this.heldBusy || !this.cart.length) { return; }
                    this.heldBusy = true;
                    try {
                        await this.stash(this.hold.label.trim());
                        this.hold.open = false;
                        this.cart = [];
                        this.groMode = false;
                        this.cartOpen = false;
                        this.bayar = '';
                        this.cust = null;
                        this.flash('Pesanan disimpan. Silakan layani pelanggan berikutnya.');
                        this.$nextTick(() => this.focusSearch());
                    } catch (e) {
                        this.flash(e.message, 'err');
                    } finally {
                        this.heldBusy = false;
                    }
                },
                resolveHeld(it) {
                    const p = this.byId(it.product_id);
                    if (!p) { return null; }
                    let u = this.unitOf(p, it.unit_id);
                    if (!u && it.satuan) { u = p.units.find(x => x.nama === it.satuan) || null; }
                    return u ? { p: p, u: u } : null;
                },
                heldInfo(h) {
                    let total = 0, n = 0;
                    (h.items || []).forEach(it => {
                        const r = this.resolveHeld(it);
                        if (!r) { return; }
                        n++;
                        const gro = !!Number(it.grosir) && r.u.harga_grosir !== null;
                        total += Math.round(this.priceOf(r.u, it.jumlah, gro) * it.jumlah);
                    });
                    return { n: n, total: total };
                },
                heldNames(h) {
                    return (h.items || []).map(it => {
                        const r = this.resolveHeld(it);
                        return r ? r.p.nama + ' ×' + this.fmt(it.jumlah) : null;
                    }).filter(Boolean).join(', ');
                },
                async recall(h) {
                    if (this.heldBusy) { return; }
                    this.heldBusy = true;
                    try {
                        // keranjang yang sedang berjalan disimpan dulu supaya tidak hilang
                        if (this.cart.length) {
                            await this.stash('');
                            this.cart = [];
                        }
                        let skip = 0;
                        const lines = [];
                        (h.items || []).forEach(it => {
                            const r = this.resolveHeld(it);
                            if (!r) { skip++; return; }
                            lines.push({
                                key: ++this.seq,
                                product_id: r.p.id,
                                unit_id: r.u.id,
                                qty: Number(it.jumlah),
                                gro: !!Number(it.grosir) && r.u.harga_grosir !== null,
                            });
                        });
                        this.groMode = !!h.gro_mode;
                        this.cart = lines;
                        this.mergeDup();
                        this.heldId = lines.length ? h.id : null;
                        this.heldOpen = false;
                        this.flash(skip
                            ? 'Pesanan dibuka. ' + skip + ' barang dilewati karena sudah tidak ada.'
                            : 'Pesanan dibuka. Harga dihitung ulang dengan harga terbaru.', skip ? 'err' : 'ok');
                        await this.loadHeld();
                    } catch (e) {
                        this.flash(e.message, 'err');
                    } finally {
                        this.heldBusy = false;
                    }
                },
                async discardHeld(h) {
                    if (!confirm('Hapus pesanan tersimpan' + (h.label ? ' "' + h.label + '"' : '') + '?')) { return; }
                    try {
                        await this.api('DELETE', this.urls.list + '/' + h.id);
                        if (this.heldId === h.id) { this.heldId = null; }
                        await this.loadHeld();
                    } catch (e) {
                        this.flash(e.message, 'err');
                    }
                },

                // ---------- popup ----------
                get mUnit() { return this.m.p ? this.unitOf(this.m.p, this.m.unitId) : null; },
                get mGroOk() { return !!this.mUnit && this.mUnit.harga_grosir !== null; },
                get mHarga() { return this.mUnit ? this.priceOf(this.mUnit, this.m.qty, this.m.gro && this.mGroOk) : 0; },
                get mSub() { return Math.round(this.mHarga * (Number(this.m.qty) || 0)); },
                focusQty() {
                    setTimeout(() => {
                        const el = this.$refs.qty;
                        if (el) { el.focus(); el.select(); }
                    }, 60);
                },
                openPick(p) {
                    const u = p.units[0];
                    this.m = { open: true, p: p, unitId: u.id, qty: 1, gro: this.groMode && u.harga_grosir !== null, editKey: null };
                    this.focusQty();
                },
                openEdit(l) {
                    const p = this.byId(l.product_id);
                    this.m = { open: true, p: p, unitId: l.unit_id, qty: l.qty, gro: !!l.gro, editKey: l.key };
                    this.focusQty();
                },
                closeModal() {
                    if (!this.m.open) { return; }
                    this.m.open = false;
                    this.$nextTick(() => this.focusSearch());
                },
                closeAll() {
                    this.closeModal();
                    this.heldOpen = false;
                    this.hold.open = false;
                    this.custOpen = false;
                },
                selectUnit(u) {
                    this.m.unitId = u.id;
                    if (u.harga_grosir === null) { this.m.gro = false; }
                    else if (this.m.editKey === null) { this.m.gro = this.groMode; }
                },
                step(d) {
                    const n = Math.round(((Number(this.m.qty) || 0) + d) * 1000) / 1000;
                    this.m.qty = n < 1 ? 1 : n;
                },
                // Enter di kolom jumlah: angka panjang = barcode barang lain, selain itu = tambahkan
                qtyEnter() {
                    const raw = String(this.m.qty).replace(/\D/g, '');
                    if (raw.length >= 8 && Number(this.m.qty) % 1 === 0) {
                        if (this.openByCode(raw)) { return; }
                        this.flash('Barcode ' + raw + ' belum terdaftar', 'err');
                        this.m.qty = 1;
                        this.focusQty();
                        return;
                    }
                    this.confirmModal();
                },
                confirmModal() {
                    const qty = Number(this.m.qty);
                    const u = this.mUnit;
                    const p = this.m.p;
                    if (!(qty > 0)) { this.flash('Jumlah harus lebih dari 0', 'err'); return; }
                    const dasar = qty * u.isi;
                    if (!p.boleh_desimal && Math.abs(dasar - Math.round(dasar)) > 0.0001) {
                        this.flash(p.nama + ': jumlah harus bilangan bulat', 'err');
                        return;
                    }
                    const gro = this.m.gro && this.mGroOk;
                    if (this.m.editKey !== null) {
                        const l = this.cart.find(x => x.key === this.m.editKey);
                        if (l) { l.unit_id = u.id; l.qty = qty; l.gro = gro; }
                        this.mergeDup();
                        this.flash('Keranjang diperbarui');
                    } else {
                        this.addLine(p, u, qty, gro);
                        this.flash(p.nama + ' ditambahkan');
                    }
                    this.closeModal();
                },
                removeFromModal() {
                    if (this.m.editKey !== null) { this.removeLine(this.m.editKey); }
                    this.closeModal();
                },

                // ---------- bayar ----------
                get bayarNum() { return Number(this.bayar) || 0; },
                get kembali() { return this.bayarNum - this.total; },
                get bisaBayar() {
                    if (!this.cart.length) { return false; }
                    if (this.metode === 'tunai') { return this.bayarNum + 0.0001 >= this.total; }
                    if (this.metode === 'kasbon') { return !!this.cust && this.bayarNum < this.total - 0.0001; }
                    return true;
                },
                quick(n) { this.bayar = n; },
            };
        }
    </script>

    @if ($products->isEmpty())
        @if (session('status'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <div class="font-semibold text-slate-900">Belum ada produk yang siap dijual</div>
            <p class="mt-1 text-sm text-slate-500">Tambahkan produk beserta harga jualnya di menu Produk.</p>
        </div>
    @else
        <form method="POST" action="{{ route('sales.store') }}"
              x-data="kasir({{ Js::from($products) }}, {{ Js::from(old('items')) }}, {{ Js::from(old('metode_bayar')) }}, {{ Js::from(old('bayar')) }}, { list: {{ Js::from(route('held.index', [], false)) }} }, {{ Js::from($customers) }}, {{ Js::from(['customer_id' => old('customer_id'), 'customer_nama' => old('customer_nama'), 'customer_telp' => old('customer_telp')]) }})"
              @keydown.escape.window="closeAll()"
              class="relative">
            @csrf

            {{-- Terhubung ke pesanan tersimpan (dihapus dari daftar setelah dibayar) --}}
            <template x-if="heldId">
                <input type="hidden" name="held_id" :value="heldId">
            </template>

            {{-- Pelanggan kasbon: pelanggan lama (id) atau pelanggan baru (nama, otomatis masuk daftar) --}}
            <template x-if="metode === 'kasbon' && cust && cust.id">
                <input type="hidden" name="customer_id" :value="cust.id">
            </template>
            <template x-if="metode === 'kasbon' && cust && !cust.id">
                <div>
                    <input type="hidden" name="customer_nama" :value="cust.nama">
                    <input type="hidden" name="customer_telp" :value="cust.telepon">
                </div>
            </template>

            {{-- Pesan singkat --}}
            <div x-cloak x-show="msg" x-transition.opacity
                 :class="msgType === 'err' ? 'bg-red-600' : 'bg-slate-900'"
                 class="fixed left-1/2 top-20 z-[80] max-w-[90vw] -translate-x-1/2 rounded-xl px-4 py-2.5 text-sm font-medium text-white shadow-lg"
                 x-text="msg"></div>

            {{-- Area kasir: di tablet dan laptop menempel dari bawah bilah atas sampai dasar layar, tidak ikut menggulir --}}
            <div class="ks-shell">

                {{-- ===== Kiri: daftar produk (menggulir sendiri) ===== --}}
                <div class="ks-left">
                    @if ($errors->any() || session('status'))
                        <div class="ks-alert space-y-3">
                            @if ($errors->any())
                                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                                    <div class="font-semibold">Transaksi belum bisa disimpan:</div>
                                    <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            @if (session('status'))
                                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                                    {{ session('status') }}
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="ks-bar sticky top-0 z-20 -mx-4 space-y-3 bg-slate-50/95 px-4 pb-3 pt-1 backdrop-blur sm:mx-0 sm:px-0">
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M21 21l-4.3-4.3"/></svg>
                            <input x-ref="search" x-model="q" @keydown.enter.prevent="scan()" type="text" autofocus autocomplete="off"
                                   placeholder="Cari nama atau scan barcode"
                                   class="block w-full rounded-2xl border border-slate-300 bg-white py-3 pl-11 pr-10 text-base shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15">
                            <button type="button" x-show="q" @click="q = ''; focusSearch()"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Hapus pencarian">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="inline-flex rounded-xl bg-slate-200/70 p-1 text-sm">
                                <template x-for="c in [['semua','Semua'],['rokok','Rokok'],['sembako','Sembako']]" :key="c[0]">
                                    <button type="button" @click="cat = c[0]"
                                            :class="cat === c[0] ? 'bg-blue-800 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                                            class="rounded-lg px-4 py-1.5 font-medium transition" x-text="c[1]"></button>
                                </template>
                            </div>

                            <button type="button" @click="loadHeld(); heldOpen = true"
                                    class="inline-flex items-center gap-2 rounded-xl bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm ring-1 ring-slate-300 transition hover:bg-slate-50">
                                <svg class="h-4 w-4 text-blue-800" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 4h14v17l-7-4-7 4V4z"/></svg>
                                Pesanan tersimpan
                                <span class="grid h-5 min-w-[1.25rem] place-items-center rounded-full px-1.5 text-xs font-bold"
                                      :class="held.length ? 'bg-blue-800 text-white' : 'bg-slate-200 text-slate-600'" x-text="held.length"></span>
                            </button>
                        </div>
                    </div>

                    <div class="ks-grid grid gap-2">
                        <template x-for="p in list" :key="p.id">
                            <button type="button" @click="openPick(p)"
                                    class="flex w-full items-center gap-3 rounded-xl border border-slate-200 bg-white px-3 py-3 text-left shadow-sm transition hover:border-blue-300 hover:bg-blue-50/40 active:bg-blue-50">
                                <span class="grid shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 text-sm font-semibold text-slate-600"
                                      style="width:3.5rem;height:3.5rem">
                                    <img x-show="p.gambar" :src="p.gambar" :alt="p.nama" loading="lazy" style="width:100%;height:100%;object-fit:cover">
                                    <span x-show="!p.gambar" x-text="p.nama.substring(0, 2).toUpperCase()"></span>
                                </span>    
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-base font-semibold text-slate-900" x-text="p.nama"></span>
                                    <span class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500">
                                        <span x-text="priceLabel(p)"></span>
                                        <span x-show="hasGrosir(p)" class="rounded bg-blue-100 px-1.5 py-0.5 text-[11px] font-semibold uppercase text-blue-800">Grosir</span>
                                    </span>
                                </span>
                                <span class="shrink-0 text-right text-xs" :class="p.stok <= 0 ? 'text-red-600' : 'text-slate-500'">
                                    stok <b x-text="fmt(p.stok)"></b>
                                </span>
                            </button>
                        </template>
                    </div>

                    <div x-cloak x-show="list.length === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                        Tidak ada barang yang cocok.
                    </div>
                </div>

                {{-- ===== Kanan: keranjang (panel penuh, menempel di tepi kanan) ===== --}}
                <div :class="cartOpen ? 'fixed inset-0 z-50 flex bg-white' : 'hidden'"
                     class="ks-cart flex-col">
                    <div class="flex min-h-0 w-full flex-1 flex-col bg-white">
                        {{-- Kepala: judul, saklar grosir, kosongkan --}}
                        <div class="flex shrink-0 items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                            <div class="flex min-w-0 items-center gap-2">
                                <button type="button" @click="cartOpen = false" class="ks-mobile-only -ml-1 rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Kembali">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                                </button>
                                <h2 class="truncate text-lg font-semibold text-slate-900">Keranjang</h2>
                                <span class="grid h-6 min-w-[1.5rem] place-items-center rounded-full bg-blue-800 px-2 text-xs font-bold text-white" x-text="jumlahBarang"></span>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <button type="button" @click="toggleGro()" class="flex items-center gap-1.5 rounded-lg px-2 py-1 hover:bg-slate-50" title="Mode grosir: semua barang memakai harga grosir">
                                    <span class="text-sm font-medium" :class="groMode ? 'text-blue-800' : 'text-slate-600'">Grosir</span>
                                    <span :class="groMode ? 'bg-blue-800' : 'bg-slate-300'" class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition">
                                        <span class="absolute top-0.5 h-4 w-4 rounded-full bg-white shadow"
                                            :style="'left:' + (groMode ? '1.125rem' : '0.125rem') + '; transition: left .15s ease'"></span>
                                    </span>  
                                </button>
                                <button type="button" x-show="cart.length" @click="clearCart()" class="rounded-lg p-1.5 text-red-600 hover:bg-red-50" title="Kosongkan keranjang" aria-label="Kosongkan keranjang">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/></svg>
                                </button>
                            </div>
                        </div>

                        {{-- Penanda: keranjang ini dari pesanan tersimpan --}}
                        <div x-cloak x-show="heldId" class="shrink-0 border-b border-blue-100 bg-blue-50 px-4 py-1.5 text-xs text-blue-900">
                            Dari pesanan tersimpan. Akan hilang dari daftar setelah dibayar.
                        </div>

                        {{-- Isi (satu-satunya bagian keranjang yang bisa digulir) --}}
                        <div class="min-h-0 flex-1 overflow-y-auto">
                            <div x-show="cart.length === 0" class="px-6 py-10 text-center">
                                <div class="mx-auto mb-2 grid h-12 w-12 place-items-center rounded-full bg-slate-100 text-slate-400">
                                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h2l2.4 10.2a1 1 0 001 .8h8.7a1 1 0 001-.8L20 7H6"/><circle cx="9" cy="19" r="1.2"/><circle cx="17" cy="19" r="1.2"/></svg>
                                </div>
                                <div class="font-medium text-slate-700">Keranjang kosong</div>
                                <div class="mt-0.5 text-sm text-slate-500">Ketuk barang atau scan barcode.</div>
                            </div>

                            <ul class="divide-y divide-slate-100">
                                <template x-for="(l, i) in cart" :key="l.key">
                                    <li class="px-4 py-2.5">
                                        <input type="hidden" :name="`items[${i}][product_id]`" :value="l.product_id">
                                        <input type="hidden" :name="`items[${i}][unit_id]`" :value="l.unit_id">
                                        <input type="hidden" :name="`items[${i}][jumlah]`" :value="l.qty">
                                        <input type="hidden" :name="`items[${i}][grosir]`" :value="view(l).gro ? 1 : 0">

                                        <div class="flex items-center gap-2">
                                            <button type="button" @click="openEdit(l)" class="min-w-0 flex-1 text-left">
                                                <span class="block truncate text-sm font-semibold uppercase tracking-tight text-slate-900" x-text="view(l).p.nama"></span>
                                                <span class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-slate-500">
                                                    <span x-text="cap(view(l).u.nama) + ' · ' + rp(view(l).harga) + ' × ' + fmt(l.qty)"></span>
                                                    <span x-show="view(l).gro" class="rounded bg-blue-100 px-1 py-px text-[10px] font-semibold uppercase text-blue-800">Grosir</span>
                                                    <span x-show="stokKurang(l)" class="font-medium text-amber-700">· stok kurang</span>
                                                </span>
                                            </button>
                                            <div class="shrink-0 text-sm font-bold text-slate-900" x-text="rp(view(l).sub)"></div>
                                            <button type="button" @click="removeLine(l.key)" class="shrink-0 rounded-md p-1 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Hapus barang">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                            </button>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        {{-- Bawah: total, bayar (menempel di dasar panel) --}}
                        <div class="ks-foot shrink-0 border-t border-slate-200 bg-slate-50/60 px-4 py-3"
                             style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom))">
                            <div class="rounded-xl bg-blue-900 px-4 py-2.5 text-white">
                                <div class="flex items-center justify-between">
                                    <span class="text-sm text-blue-200">Total</span>
                                    <span class="text-2xl font-bold tracking-tight" x-text="rp(total)"></span>
                                </div>
                                <div x-cloak x-show="metode === 'tunai' && cart.length && bayar !== ''" class="flex items-center justify-between text-sm">
                                    <span class="text-blue-200" x-text="kembali >= 0 ? 'Kembalian' : 'Kurang'"></span>
                                    <span class="font-bold" :class="kembali >= 0 ? 'text-emerald-300' : 'text-red-300'" x-text="rp(Math.abs(kembali))"></span>
                                </div>
                                <div x-cloak x-show="metode === 'kasbon' && cart.length" class="flex items-center justify-between text-sm">
                                    <span class="text-blue-200">Jadi utang</span>
                                    <span class="font-bold text-amber-300" x-text="rp(sisaUtang)"></span>
                                </div>
                            </div>

                            <input type="hidden" name="metode_bayar" :value="metode">
                            <div class="grid grid-cols-4 gap-1.5">
                                <template x-for="mm in [['tunai','Tunai'],['qris','QRIS'],['transfer','Transfer'],['kasbon','Kasbon']]" :key="mm[0]">
                                    <button type="button" @click="metode = mm[0]"
                                            :class="metode === mm[0] ? (mm[0] === 'kasbon' ? 'text-white shadow-sm' : 'bg-blue-800 text-white shadow-sm') : 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-100'"
                                            :style="metode === 'kasbon' && mm[0] === 'kasbon' ? 'background-color:#f59e0b' : ''"
                                            class="rounded-xl px-0.5 py-2 text-[13px] font-medium transition" x-text="mm[1]"></button>
                                </template>
                            </div>

                            {{-- Tunai --}}
                            <div x-show="metode === 'tunai'" class="space-y-2">
                                <input id="bayar" type="number" min="0" step="any" inputmode="decimal" x-model="bayar" placeholder="Uang diterima (Rp)"
                                       :name="metode === 'tunai' ? 'bayar' : null"
                                       class="block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15">
                                <div class="grid grid-cols-4 gap-1.5">
                                    <button type="button" @click="quick(total)" :disabled="!cart.length"
                                            class="rounded-lg bg-emerald-50 py-1.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 transition hover:bg-emerald-100 disabled:opacity-40">Uang pas</button>
                                    <template x-for="n in [20000, 50000, 100000]" :key="n">
                                        <button type="button" @click="quick(n)"
                                                class="rounded-lg bg-white py-1.5 text-xs font-medium text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-100" x-text="Math.round(n / 1000) + 'rb'"></button>
                                    </template>
                                </div>
                            </div>

                            {{-- Kasbon --}}
                            <div x-cloak x-show="metode === 'kasbon'" class="space-y-2">
                                <button type="button" @click="openCust()"
                                        class="flex w-full items-center justify-between gap-2 rounded-xl border bg-white px-3.5 py-2 text-left text-sm shadow-sm transition hover:bg-slate-50"
                                        :class="cust ? 'border-amber-300' : 'border-dashed border-slate-300'">
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold" :class="cust ? 'text-slate-900' : 'text-slate-500'" x-text="cust ? cust.nama : 'Pilih pelanggan'"></span>
                                        <span x-show="cust" class="block text-xs text-slate-500"
                                              x-text="cust ? (cust.baru ? 'Pelanggan baru, otomatis masuk daftar' : 'Utang sekarang ' + rp(cust.utang)) : ''"></span>
                                    </span>
                                    <span class="shrink-0 text-xs font-medium text-blue-800" x-text="cust ? 'Ganti' : 'Pilih'"></span>
                                </button>
                                <input id="muka" type="number" min="0" step="any" inputmode="decimal" x-model="bayar" placeholder="Uang muka (boleh kosong)"
                                       :name="metode === 'kasbon' ? 'bayar' : null"
                                       class="block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm shadow-sm placeholder:text-slate-400 focus:border-amber-500 focus:outline-none focus:ring-4 focus:ring-amber-500/15">
                                <p x-show="mukaTerlaluBesar" class="text-xs font-medium text-red-600">Uang muka harus kurang dari total. Kalau lunas, pilih Tunai, QRIS, atau Transfer.</p>
                                <p x-show="lewatLimit" class="text-xs font-medium text-red-600"
                                   x-text="cust ? 'Melewati limit ' + rp(cust.limit) + '. Utang jadi ' + rp(cust.utang + sisaUtang) + '.' : ''"></p>
                            </div>

                            <div class="flex gap-2">
                                <button type="button" @click="openHold()" :disabled="!cart.length"
                                        class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-white px-4 py-3 text-sm font-semibold text-blue-800 ring-1 ring-blue-300 transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:text-slate-400 disabled:ring-slate-200 disabled:hover:bg-white">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 4h14v17l-7-4-7 4V4z"/></svg>
                                    Simpan
                                </button>
                                <button type="submit" :disabled="!bisaBayar"
                                        class="min-w-0 flex-1 rounded-xl bg-emerald-600 px-4 py-3 text-base font-semibold text-white shadow-sm shadow-emerald-600/25 transition hover:bg-emerald-700 active:bg-emerald-800 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-500 disabled:shadow-none"
                                        x-text="metode === 'kasbon' ? 'Catat kasbon' : 'Bayar'">
                                    Bayar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bar keranjang di HP --}}
            <div x-cloak x-show="cart.length > 0 && !cartOpen && !m.open && !heldOpen && !custOpen"
                 class="ks-mobile-only fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 px-4 pt-3 backdrop-blur"
                 style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom))">
                <button type="button" @click="cartOpen = true"
                        class="flex w-full items-center justify-between rounded-2xl bg-blue-800 px-4 py-3.5 text-white shadow-lg shadow-blue-900/25 active:bg-blue-900">
                    <span class="flex items-center gap-2.5 text-sm font-medium">
                        <span class="grid h-7 min-w-[1.75rem] place-items-center rounded-full bg-white/20 px-2 text-sm font-bold" x-text="jumlahBarang"></span>
                        Lihat keranjang
                    </span>
                    <span class="text-base font-bold" x-text="rp(total)"></span>
                </button>
            </div>

            {{-- ===== Popup pilih barang ===== --}}
            <div x-cloak x-show="m.open" x-transition.opacity
                 class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4"
                 @click.self="closeModal()">
                <div class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:max-w-md sm:rounded-3xl" @click.stop>
                    <template x-if="m.p">
                        <div class="flex min-h-0 flex-1 flex-col">
                            {{-- Judul --}}
                            <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-4">
                                <button type="button" @click="closeModal()" class="-ml-1 rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Tutup">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                </button>
                                <img x-show="m.p.gambar" :src="m.p.gambar" :alt="m.p.nama"
                                     class="shrink-0 rounded-xl border border-slate-200"
                                     style="width:3.5rem;height:3.5rem;object-fit:cover">
                                <div class="min-w-0">
                                    <div class="truncate text-base font-bold uppercase tracking-tight text-slate-900" x-text="m.p.nama"></div>
                                    <div class="text-xs text-slate-500" x-text="'Stok ' + fmt(m.p.stok) + ' ' + m.p.satuan_dasar"></div>
                                </div>
                            </div>

                            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4">
                                {{-- Varian --}}
                                <div>
                                    <div class="mb-2 text-sm font-semibold text-slate-800">Varian</div>
                                    <div class="space-y-2">
                                        <template x-for="u in m.p.units" :key="u.id">
                                            <button type="button" @click="selectUnit(u)"
                                                    :class="String(m.unitId) === String(u.id) ? 'border-blue-800 bg-blue-50 ring-2 ring-blue-800/15' : 'border-slate-200 bg-white hover:bg-slate-50'"
                                                    class="flex w-full items-center gap-3 rounded-xl border px-4 py-3 text-left transition">
                                                <span class="grid h-5 w-5 shrink-0 place-items-center rounded-full border-2"
                                                      :class="String(m.unitId) === String(u.id) ? 'border-blue-800' : 'border-slate-300'">
                                                    <span x-show="String(m.unitId) === String(u.id)" class="h-2.5 w-2.5 rounded-full bg-blue-800"></span>
                                                </span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block font-semibold text-slate-900" x-text="cap(u.nama) + (u.isi > 1 ? ' (isi ' + fmt(u.isi) + ')' : '')"></span>
                                                    <span class="block text-xs text-slate-500" x-show="tierText(u)" x-text="tierText(u)"></span>
                                                </span>
                                                <span class="shrink-0 font-bold text-blue-900" x-text="rp(priceOf(u, String(m.unitId) === String(u.id) ? m.qty : 1, false))"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>

                                {{-- Jenis harga --}}
                                <div x-show="mGroOk">
                                    <div class="mb-2 text-sm font-semibold text-slate-800">Harga</div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button type="button" @click="m.gro = false"
                                                :class="!m.gro ? 'border-blue-800 bg-blue-50 ring-2 ring-blue-800/15' : 'border-slate-200 bg-white hover:bg-slate-50'"
                                                class="rounded-xl border px-3 py-2.5 text-left transition">
                                            <span class="block text-sm font-semibold text-slate-900">Normal</span>
                                            <span class="block text-xs text-slate-500" x-text="mUnit ? rp(priceOf(mUnit, m.qty, false)) : ''"></span>
                                        </button>
                                        <button type="button" @click="m.gro = true"
                                                :class="m.gro ? 'border-blue-800 bg-blue-50 ring-2 ring-blue-800/15' : 'border-slate-200 bg-white hover:bg-slate-50'"
                                                class="rounded-xl border px-3 py-2.5 text-left transition">
                                            <span class="block text-sm font-semibold text-slate-900">Grosir</span>
                                            <span class="block text-xs text-slate-500" x-text="mUnit ? rp(priceOf(mUnit, m.qty, true)) : ''"></span>
                                            <span class="block text-[11px] text-slate-400" x-show="mUnit && mUnit.grosir.length > 1"
                                                  x-text="mUnit ? mUnit.grosir.map(t => fmt(t.min_qty) + '+ ' + rp(t.harga)).join(' · ') : ''"></span>                                        </button>
                                    </div>
                                </div>

                                {{-- Jumlah --}}
                                <div>
                                    <div class="mb-2 text-sm font-semibold text-slate-800">Jumlah barang</div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="step(-1)"
                                                class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-white text-xl font-semibold text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-100 active:bg-slate-200">−</button>
                                        <input x-ref="qty" type="number" min="0" step="any" inputmode="decimal" x-model="m.qty" @keydown.enter.prevent="qtyEnter()"
                                               class="block h-12 w-full rounded-xl border border-slate-300 bg-white text-center text-lg font-bold text-slate-900 shadow-sm focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15">
                                        <button type="button" @click="step(1)"
                                                class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-white text-xl font-semibold text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-100 active:bg-slate-200">+</button>
                                    </div>
                                    <p x-show="mUnit && mUnit.isi > 1 && Number(m.qty) > 0 && Number(m.qty) < 100000" class="mt-2 text-xs text-slate-500"
                                       x-text="mUnit ? '= ' + fmt(Number(m.qty) * mUnit.isi) + ' ' + m.p.satuan_dasar : ''"></p>
                                </div>
                            </div>

                            {{-- Aksi --}}
                            <div class="space-y-2 border-t border-slate-100 bg-slate-50/60 px-5 py-4"
                                 style="padding-bottom: calc(1rem + env(safe-area-inset-bottom))">
                                <div class="flex items-baseline justify-between text-sm">
                                    <span class="text-slate-600">
                                        <span x-text="rp(mHarga)"></span> × <span x-text="fmt(Number(m.qty) || 0)"></span>
                                        <span x-show="m.gro && mGroOk" class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-[11px] font-semibold uppercase text-blue-800">Grosir</span>
                                    </span>
                                    <span class="text-lg font-bold text-slate-900" x-text="rp(mSub)"></span>
                                </div>
                                <button type="button" @click="confirmModal()"
                                        class="w-full rounded-xl bg-blue-800 px-4 py-3.5 text-base font-semibold text-white shadow-sm transition hover:bg-blue-900 active:bg-blue-950"
                                        x-text="m.editKey !== null ? 'Simpan perubahan' : 'Tambah ke keranjang'"></button>
                                <button type="button" x-show="m.editKey !== null" @click="removeFromModal()"
                                        class="w-full rounded-xl px-4 py-2.5 text-sm font-medium text-red-600 transition hover:bg-red-50">Hapus dari keranjang</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- ===== Popup pilih pelanggan (kasbon) ===== --}}
            <div x-cloak x-show="custOpen" x-transition.opacity
                 class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4"
                 @click.self="custOpen = false">
                <div class="flex max-h-[85vh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:max-w-md sm:rounded-3xl" @click.stop>
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div>
                            <div class="text-base font-bold text-slate-900">Pilih pelanggan</div>
                            <div class="text-xs text-slate-500">Belum ada? Ketik namanya, lalu tambahkan sebagai pelanggan baru.</div>
                        </div>
                        <button type="button" @click="custOpen = false" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Tutup">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>

                    <div class="px-5 pt-4">
                        <input x-ref="custSearch" x-model="custQ" type="text" autocomplete="off" placeholder="Cari nama atau nomor HP"
                               @keydown.enter.prevent="custMatches.length === 1 ? pickCust(custMatches[0]) : null"
                               class="{{ $input }}">
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                        <div x-show="custMatches.length === 0" class="px-3 py-6 text-center text-sm text-slate-500">
                            Tidak ada pelanggan yang cocok.
                        </div>
                        <template x-for="c in custMatches" :key="c.id">
                            <button type="button" @click="pickCust(c)"
                                    class="flex w-full items-center justify-between gap-3 rounded-xl px-3 py-3 text-left transition hover:bg-slate-50 active:bg-slate-100">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-slate-900" x-text="c.nama"></span>
                                    <span class="block text-xs text-slate-500" x-text="c.telepon || 'Tanpa nomor HP'"></span>
                                </span>
                                <span class="shrink-0 text-right">
                                    <span x-show="c.utang > 0" class="block text-sm font-bold text-amber-600" x-text="rp(c.utang)"></span>
                                    <span x-show="c.utang > 0" class="block text-[11px] text-slate-500">sisa utang</span>
                                    <span x-show="c.utang <= 0" class="text-xs font-medium text-emerald-700">Lunas</span>
                                </span>
                            </button>
                        </template>
                    </div>
                                        <div x-show="custQ.trim() && !custExact" class="space-y-2 border-t border-slate-100 bg-slate-50/60 px-5 py-4">
                        <div class="text-sm text-slate-600">Tambahkan <b class="text-slate-900" x-text="custQ.trim()"></b> sebagai pelanggan baru</div>
                        <input x-model="custTelp" type="text" inputmode="tel" maxlength="30" placeholder="Nomor HP (boleh kosong)" class="{{ $input }}">
                        <button type="button" @click="newCust()"
                                class="w-full rounded-xl bg-blue-800 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-900">Tambah dan pilih</button>
                    </div>
                </div>
            </div>

            {{-- ===== Popup beri nama pesanan yang disimpan ===== --}}
            <div x-cloak x-show="hold.open" x-transition.opacity
                 class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4"
                 @click.self="hold.open = false">
                <div class="w-full overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:max-w-sm sm:rounded-3xl" @click.stop>
                    <div class="space-y-4 px-5 py-5">
                        <div>
                            <div class="text-base font-bold text-slate-900">Simpan pesanan ini?</div>
                            <p class="mt-1 text-sm text-slate-500">
                                <span x-text="jumlahBarang"></span> barang · <span class="font-semibold text-slate-700" x-text="rp(total)"></span>.
                                Stok belum berkurang sampai pesanan dibayar.
                            </p>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700" for="holdLabel">Nama pesanan <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                            <input id="holdLabel" x-ref="holdLabel" x-model="hold.label" maxlength="60" type="text"
                                   @keydown.enter.prevent="saveHold()"
                                   placeholder="mis. Bu Siti, motor merah"
                                   class="{{ $input }}">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" @click="hold.open = false"
                                    class="rounded-xl px-4 py-3 text-sm font-medium text-slate-600 ring-1 ring-slate-300 transition hover:bg-slate-50">Batal</button>
                            <button type="button" @click="saveHold()" :disabled="heldBusy"
                                    class="rounded-xl bg-blue-800 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-900 disabled:opacity-60">Simpan</button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ===== Daftar pesanan tersimpan ===== --}}
            <div x-cloak x-show="heldOpen" x-transition.opacity
                 class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4"
                 @click.self="heldOpen = false">
                <div class="flex max-h-[85vh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:max-w-lg sm:rounded-3xl" @click.stop>
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div>
                            <div class="text-base font-bold text-slate-900">Pesanan tersimpan</div>
                            <div class="text-xs text-slate-500">Pilih <b>Buka</b> untuk melanjutkan ke keranjang.</div>
                        </div>
                        <button type="button" @click="heldOpen = false" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Tutup">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto">
                        <div x-show="held.length === 0" class="px-6 py-12 text-center">
                            <div class="font-medium text-slate-700">Belum ada pesanan tersimpan</div>
                            <div class="mt-1 text-sm text-slate-500">Tekan <b>Simpan</b> di keranjang kalau pelanggan lain perlu didahulukan.</div>
                        </div>

                        <ul class="divide-y divide-slate-100">
                            <template x-for="h in held" :key="h.id">
                                <li class="space-y-2 px-5 py-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="truncate font-semibold text-slate-900" x-text="h.label || 'Pesanan tanpa nama'"></div>
                                            <div class="text-xs text-slate-500" x-text="h.waktu + (h.oleh ? ' · ' + h.oleh : '')"></div>
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <div class="font-bold text-slate-900" x-text="rp(heldInfo(h).total)"></div>
                                            <div class="text-xs text-slate-500" x-text="heldInfo(h).n + ' barang'"></div>
                                        </div>
                                    </div>
                                    <p class="line-clamp-2 text-sm text-slate-500" x-text="heldNames(h)"></p>
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button" @click="discardHeld(h)"
                                                class="rounded-lg px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50">Hapus</button>
                                        <button type="button" @click="recall(h)" :disabled="heldBusy"
                                                class="rounded-lg bg-blue-800 px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-blue-900 disabled:opacity-60">Buka</button>
                                    </div>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
            </div>
        </form>
    @endif
</x-app-layout>
