<x-app-layout>
    @php
        $user = auth()->user();
        $isOwner = $user->role === 'owner';
        $totalProduk = \App\Models\Product::where('aktif', true)->count();
        $stokMenipis = \App\Models\Product::where('aktif', true)->whereColumn('stok', '<=', 'stok_minimum')->count();
        $penjualanHariIni = \App\Models\Sale::where('status', 'selesai')->whereDate('created_at', today());
        $omzetHariIni = (clone $penjualanHariIni)->sum('total');
        $transaksiHariIni = (clone $penjualanHariIni)->count();
    @endphp

    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Halo, {{ $user->name }} 👋</h1>
        <p class="text-sm text-slate-500">Ringkasan toko hari ini.</p>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-sm text-slate-500">Omzet hari ini</div>
            <div class="mt-2 text-3xl font-bold text-slate-900">Rp{{ number_format($omzetHariIni, 0, ',', '.') }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-sm text-slate-500">Transaksi hari ini</div>
            <div class="mt-2 text-3xl font-bold text-slate-900">{{ $transaksiHariIni }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-sm text-slate-500">Stok menipis</div>
            <div class="mt-2 text-3xl font-bold {{ $stokMenipis > 0 ? 'text-red-600' : 'text-slate-900' }}">{{ $stokMenipis }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-sm text-slate-500">Total produk</div>
            <div class="mt-2 text-3xl font-bold text-slate-900">{{ $totalProduk }}</div>
        </div>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        <a href="{{ route('sales.create') }}"
           class="group rounded-2xl border border-emerald-200 bg-emerald-50 p-5 shadow-sm transition hover:border-emerald-400 hover:shadow">
            <div class="font-semibold text-emerald-900">Buka kasir</div>
            <p class="mt-1 text-sm text-emerald-800/80">Mulai transaksi baru.</p>
            <span class="mt-3 inline-block text-sm font-medium text-emerald-700 group-hover:underline">Mulai →</span>
        </a>

        <a href="{{ route('products.index') }}"
           class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-emerald-300 hover:shadow">
            <div class="font-semibold text-slate-900">Lihat produk</div>
            <p class="mt-1 text-sm text-slate-500">Cek stok dan harga jual bertingkat.</p>
            <span class="mt-3 inline-block text-sm font-medium text-emerald-600 group-hover:underline">Buka →</span>
        </a>

        @if ($isOwner)
            <a href="{{ route('stock.index') }}"
               class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-emerald-300 hover:shadow">
                <div class="font-semibold text-slate-900">Catat stok masuk</div>
                <p class="mt-1 text-sm text-slate-500">Barang datang per slop, bal, atau kardus.</p>
                <span class="mt-3 inline-block text-sm font-medium text-emerald-600 group-hover:underline">Catat →</span>
            </a>

            <a href="{{ route('products.create') }}"
               class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-emerald-300 hover:shadow">
                <div class="font-semibold text-slate-900">Tambah produk baru</div>
                <p class="mt-1 text-sm text-slate-500">Rokok atau sembako, lengkap dengan satuan dan harga.</p>
                <span class="mt-3 inline-block text-sm font-medium text-emerald-600 group-hover:underline">Tambah →</span>
            </a>
        @endif
    </div>
</x-app-layout>