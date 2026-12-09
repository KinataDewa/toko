<x-app-layout>
    @php
        $user = auth()->user();
        $isOwner = $user->role === 'owner';
        $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
        $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
        $hariPendek = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

        $totalProduk = \App\Models\Product::where('aktif', true)->count();
        $menipis = \App\Models\Product::where('aktif', true)->whereColumn('stok', '<=', 'stok_minimum')->orderBy('stok')->limit(5)->get();
        $stokMenipis = \App\Models\Product::where('aktif', true)->whereColumn('stok', '<=', 'stok_minimum')->count();

        // kasir hanya melihat penjualannya sendiri
        $scope = fn () => \App\Models\Sale::query()->when(! $isOwner, fn ($q) => $q->where('user_id', $user->id));

        $hariIni = $scope()->where('status', 'selesai')->whereDate('created_at', today());
        $omzetHariIni = (float) (clone $hariIni)->sum('total');
        $transaksiHariIni = (clone $hariIni)->count();

        $labaHariIni = $isOwner
            ? (float) \Illuminate\Support\Facades\DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.status', 'selesai')
                ->whereDate('sales.created_at', today())
                ->sum(\Illuminate\Support\Facades\DB::raw('sale_items.subtotal - sale_items.modal'))
            : 0;

        // omzet 7 hari terakhir
        $omzetHarian = $scope()->where('status', 'selesai')
            ->whereDate('created_at', '>=', today()->subDays(6))
            ->selectRaw('DATE(created_at) as tgl, SUM(total) as omzet')
            ->groupBy('tgl')->get()->keyBy('tgl');
        $tujuh = collect(range(6, 0))->map(function ($d) use ($omzetHarian) {
            $tgl = today()->subDays($d);
            return ['tgl' => $tgl, 'omzet' => (float) ($omzetHarian[$tgl->toDateString()]->omzet ?? 0)];
        });
        $maxTujuh = max(1, $tujuh->max('omzet'));

        $terakhir = $scope()->with('user')->latest()->limit(5)->get();
    @endphp

    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Halo, {{ $user->name }} 👋</h1>
        <p class="text-sm text-slate-500">Ringkasan toko hari ini.</p>
    </x-slot>

    {{-- Angka hari ini --}}
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex items-center gap-2.5">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-blue-50 text-blue-800">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.7 0-3 .9-3 2s1.3 2 3 2 3 .9 3 2-1.3 2-3 2m0-8V6m0 12v-2"/></svg>
                </span>
                <span class="text-xs text-slate-500 sm:text-sm">Omzet hari ini</span>
            </div>
            <div class="mt-3 truncate text-xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ $rp($omzetHariIni) }}</div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex items-center gap-2.5">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-blue-50 text-blue-800">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5h6M9 9h6M9 13h3M6 3h12v18l-3-2-3 2-3-2-3 2z"/></svg>
                </span>
                <span class="text-xs text-slate-500 sm:text-sm">Transaksi hari ini</span>
            </div>
            <div class="mt-3 text-xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ $transaksiHariIni }}</div>
        </div>

        @if ($isOwner)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex items-center gap-2.5">
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-50 text-emerald-600">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8M15 7h6v6"/></svg>
                    </span>
                    <span class="text-xs text-slate-500 sm:text-sm">Laba hari ini</span>
                </div>
                <div class="mt-3 truncate text-xl font-bold tracking-tight text-emerald-600 sm:text-3xl">{{ $rp($labaHariIni) }}</div>
            </div>
        @endif

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex items-center gap-2.5">
                <span class="grid h-8 w-8 place-items-center rounded-lg {{ $stokMenipis > 0 ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-500' }}">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L2.4 18a2 2 0 001.7 3h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                </span>
                <span class="text-xs text-slate-500 sm:text-sm">Stok menipis</span>
            </div>
            <div class="mt-3 text-xl font-bold tracking-tight sm:text-3xl {{ $stokMenipis > 0 ? 'text-red-600' : 'text-slate-900' }}">{{ $stokMenipis }}</div>
        </div>
    </div>

    {{-- Pintasan --}}
    <div class="mt-4 grid gap-3 sm:mt-5 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">
        <a href="{{ route('sales.create') }}"
           class="group flex items-center gap-4 rounded-2xl bg-blue-800 p-4 shadow-sm shadow-blue-900/20 transition hover:bg-blue-900">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/15 text-white ring-1 ring-white/20">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h18v4H3zM5 7v14h14V7M9 11h6"/></svg>
            </span>
            <span>
                <span class="block font-semibold text-white">Buka kasir</span>
                <span class="block text-sm text-blue-100">Mulai transaksi baru</span>
            </span>
        </a>

        <a href="{{ route('products.index') }}"
           class="group flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:shadow">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 transition group-hover:bg-blue-50 group-hover:text-blue-800">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4v10l8 4 8-4zM4 7l8 4 8-4M12 11v10"/></svg>
            </span>
            <span>
                <span class="block font-semibold text-slate-900">Lihat produk</span>
                <span class="block text-sm text-slate-500">{{ $totalProduk }} produk aktif</span>
            </span>
        </a>

        @if ($isOwner)
            <a href="{{ route('stock.index') }}"
               class="group flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:shadow">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 transition group-hover:bg-blue-50 group-hover:text-blue-800">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                </span>
                <span>
                    <span class="block font-semibold text-slate-900">Catat stok masuk</span>
                    <span class="block text-sm text-slate-500">Barang datang</span>
                </span>
            </a>

            <a href="{{ route('products.create') }}"
               class="group flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:shadow">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 transition group-hover:bg-blue-50 group-hover:text-blue-800">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                </span>
                <span>
                    <span class="block font-semibold text-slate-900">Tambah produk</span>
                    <span class="block text-sm text-slate-500">Rokok atau sembako</span>
                </span>
            </a>
        @else
            <a href="{{ route('sales.index') }}"
               class="group flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:shadow">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 transition group-hover:bg-blue-50 group-hover:text-blue-800">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
                <span>
                    <span class="block font-semibold text-slate-900">Riwayat</span>
                    <span class="block text-sm text-slate-500">Transaksi hari ini</span>
                </span>
            </a>
        @endif
    </div>

    <div class="mt-4 grid gap-4 sm:mt-5 lg:grid-cols-3">
        {{-- Grafik 7 hari --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
            <div class="flex items-baseline justify-between">
                <h2 class="font-semibold text-slate-900">Omzet 7 hari terakhir</h2>
                <span class="text-sm font-semibold text-slate-700">{{ $rp($tujuh->sum('omzet')) }}</span>
            </div>

            <div class="relative mt-6 h-40">
                <div class="absolute inset-x-0 top-0 border-t border-dashed border-slate-200"></div>
                <div class="absolute inset-x-0 top-1/2 border-t border-dashed border-slate-200"></div>
                <div class="absolute inset-x-0 bottom-0 border-t border-slate-200"></div>
                <div class="absolute inset-0 grid grid-cols-7 items-end gap-2 sm:gap-4">
                    @foreach ($tujuh as $t)
                        @php $tinggi = $t['omzet'] > 0 ? max(5, round(($t['omzet'] / $maxTujuh) * 100)) : 0; @endphp
                        <div class="flex h-full items-end justify-center" title="{{ $rp($t['omzet']) }}">
                            <div class="w-full max-w-[2.25rem] rounded-t-md {{ $t['tgl']->isToday() ? 'bg-blue-800' : 'bg-blue-200' }}" style="height: {{ $tinggi }}%"></div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="mt-2 grid grid-cols-7 gap-2 text-center text-xs sm:gap-4">
                @foreach ($tujuh as $t)
                    <div class="{{ $t['tgl']->isToday() ? 'font-semibold text-blue-800' : 'text-slate-400' }}">{{ $hariPendek[$t['tgl']->dayOfWeek] }}</div>
                @endforeach
            </div>
        </section>

        {{-- Stok menipis --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-slate-900">Perlu dibeli</h2>
            @if ($menipis->isEmpty())
                <div class="flex h-40 flex-col items-center justify-center text-center">
                    <span class="grid h-11 w-11 place-items-center rounded-full bg-emerald-50 text-emerald-600">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <p class="mt-3 text-sm text-slate-500">Semua stok masih aman.</p>
                </div>
            @else
                <ul class="mt-3 divide-y divide-slate-100">
                    @foreach ($menipis as $p)
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <span class="truncate font-medium text-slate-800">{{ $p->nama }}</span>
                            <span class="shrink-0 rounded-md bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-600">
                                sisa {{ $fmt($p->stok) }} {{ $p->satuan_dasar }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    {{-- Transaksi terakhir --}}
    <section class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm sm:mt-5">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
            <h2 class="font-semibold text-slate-900">Transaksi terakhir</h2>
            <a href="{{ route('sales.index') }}" class="text-sm font-medium text-blue-800 hover:underline">Lihat semua</a>
        </div>
        @if ($terakhir->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-slate-500">Belum ada transaksi.</div>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($terakhir as $s)
                    <li>
                        <a href="{{ route('sales.receipt', $s) }}" class="flex items-center justify-between gap-3 px-5 py-3 text-sm transition hover:bg-slate-50">
                            <div class="min-w-0">
                                <div class="truncate font-medium text-slate-900">{{ $s->invoice }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ $s->created_at->format('d/m H:i') }} · {{ $s->user?->name ?? '-' }} · {{ ucfirst($s->metode_bayar) }}
                                </div>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="font-semibold {{ $s->status === 'batal' ? 'text-slate-400 line-through' : 'text-slate-900' }}">{{ $rp($s->total) }}</div>
                                @if ($s->status === 'batal')
                                    <div class="text-xs font-medium text-red-500">Batal</div>
                                @endif
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-app-layout>