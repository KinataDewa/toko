<x-app-layout>
    @php
        $isOwner = auth()->user()->role === 'owner';

        // 2,500 -> "2,5" ; 10,000 -> "10"
        $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', ''), '0'), ',');

        // 450 bungkus -> "2 bal 5 slop"
        $breakdown = function ($product) use ($fmt) {
            $sisa = (float) $product->stok;
            $parts = [];
            foreach ($product->units->sortByDesc('isi') as $u) {
                $isi = (float) $u->isi;
                if ($isi <= 1) { continue; }
                $n = floor($sisa / $isi);
                if ($n > 0) {
                    $parts[] = $fmt($n) . ' ' . $u->nama;
                    $sisa -= $n * $isi;
                }
            }
            if ($sisa > 0 || empty($parts)) {
                $parts[] = $fmt($sisa) . ' ' . $product->satuan_dasar;
            }
            return implode(' ', $parts);
        };
    @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Produk</h1>
                <p class="text-sm text-slate-500">Daftar barang, stok, dan harga jual bertingkat.</p>
            </div>
            @if (auth()->user()->role === 'owner')
                <a href="{{ route('products.create') }}"
                   class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                    Tambah produk
                </a>
            @endif
        </div>
    </x-slot>

    @if (session('status'))
        <div class="mb-4 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($isOwner)
        <div class="mb-4 inline-flex rounded-xl bg-slate-200/70 p-1 text-sm">
            <a href="{{ route('products.index', array_filter(['q' => request('q')])) }}"
               class="rounded-lg px-4 py-1.5 font-medium {{ ! $arsip ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600' }}">Aktif</a>
            <a href="{{ route('products.index', array_filter(['q' => request('q'), 'arsip' => 1])) }}"
               class="rounded-lg px-4 py-1.5 font-medium {{ $arsip ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600' }}">Nonaktif</a>
        </div>
    @endif

    <form method="GET" class="mb-5 flex gap-2">
        @if ($arsip)
            <input type="hidden" name="arsip" value="1">
        @endif
        <div class="relative w-full sm:max-w-sm">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M21 21l-4.3-4.3"/></svg>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama atau barcode"
                   class="block w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
        </div>
        <button class="rounded-xl bg-slate-800 px-4 py-2.5 text-sm font-medium text-white hover:bg-slate-700">Cari</button>
        @if (request('q'))
            <a href="{{ route('products.index', $arsip ? ['arsip' => 1] : []) }}" class="grid place-items-center rounded-xl px-3 text-sm text-slate-500 hover:bg-slate-200">Reset</a>
        @endif
    </form>

    @if ($products->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <div class="font-semibold text-slate-900">{{ $arsip ? 'Tidak ada produk nonaktif' : 'Belum ada produk' }}</div>
            <p class="mt-1 text-sm text-slate-500">
                {{ request('q') ? 'Tidak ada produk yang cocok dengan pencarianmu.' : ($arsip ? 'Produk yang dinonaktifkan akan muncul di sini.' : 'Tambahkan produk pertama untuk mulai.') }}
            </p>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
            @foreach ($products as $p)
                @php
                    $menipis = $p->aktif && (float) $p->stok <= (float) $p->stok_minimum;
                    $punyaSatuanBesar = $p->units->contains(fn ($u) => (float) $u->isi > 1);
                @endphp
                <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm {{ $p->aktif ? '' : 'opacity-75' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="truncate font-semibold text-slate-900">{{ $p->nama }}</h3>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                <span class="rounded-md px-2 py-0.5 font-medium {{ $p->kategori === 'rokok' ? 'bg-amber-100 text-amber-700' : 'bg-sky-100 text-sky-700' }}">
                                    {{ ucfirst($p->kategori) }}
                                </span>
                                @if ($p->barcode)
                                    <span class="text-slate-400">{{ $p->barcode }}</span>
                                @endif
                            </div>
                        </div>
                        @if (! $p->aktif)
                            <span class="shrink-0 rounded-md bg-slate-200 px-2 py-1 text-xs font-semibold text-slate-600">Nonaktif</span>
                        @elseif ($menipis)
                            <span class="shrink-0 rounded-md bg-red-100 px-2 py-1 text-xs font-semibold text-red-700">Stok menipis</span>
                        @endif
                    </div>

                    <div class="mt-4">
                        <div class="text-xs uppercase tracking-wide text-slate-400">Stok</div>
                        <div class="text-2xl font-bold {{ $menipis ? 'text-red-600' : 'text-slate-900' }}">
                            {{ $fmt($p->stok) }} <span class="text-sm font-medium text-slate-500">{{ $p->satuan_dasar }}</span>
                        </div>
                        @if ($punyaSatuanBesar && (float) $p->stok > 0)
                            <div class="text-xs text-slate-500">= {{ $breakdown($p) }}</div>
                        @endif
                    </div>

                    <div class="mt-4 space-y-2">
                        <div class="text-xs uppercase tracking-wide text-slate-400">Harga jual</div>
                        @foreach ($p->units as $unit)
                            <div class="rounded-xl bg-slate-50 p-3">
                                <div class="flex items-baseline justify-between">
                                    <span class="text-sm font-semibold text-slate-800">{{ ucfirst($unit->nama) }}</span>
                                    @if ((float) $unit->isi > 1)
                                        <span class="text-xs text-slate-500">isi {{ $fmt($unit->isi) }} {{ $p->satuan_dasar }}</span>
                                    @endif
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    @foreach ($unit->prices as $price)
                                        <span class="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-xs ring-1 ring-slate-200">
                                            <span class="text-slate-500">{{ $fmt($price->min_qty) }}+</span>
                                            <span class="font-semibold text-slate-900">Rp{{ number_format($price->harga, 0, ',', '.') }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($isOwner)
                        <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-4">
                            <div class="text-xs text-slate-500">
                                Harga beli: <span class="font-medium text-slate-700">Rp{{ number_format($p->harga_beli, 0, ',', '.') }}</span> / {{ $p->satuan_dasar }}
                            </div>
                            <div class="flex items-center gap-1">
                                <a href="{{ route('products.edit', $p) }}"
                                   class="rounded-lg px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100">Edit</a>
                                <form method="POST" action="{{ route('products.toggle', $p) }}"
                                      onsubmit="return confirm('{{ $p->aktif ? 'Nonaktifkan' : 'Aktifkan kembali' }} produk ini?')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                            class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $p->aktif ? 'text-red-600 hover:bg-red-50' : 'text-emerald-600 hover:bg-emerald-50' }}">
                                        {{ $p->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="mt-6">{{ $products->links() }}</div>
    @endif
</x-app-layout>