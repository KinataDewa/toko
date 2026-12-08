@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
    $metodeLabel = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer'];
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20';

    $modal = $omzet - $laba;
    $margin = $omzet > 0 ? ($laba / $omzet) * 100 : 0;
    $rata = $jumlah > 0 ? $omzet / $jumlah : 0;

    $hariIni = today()->toDateString();
    $tujuhHari = today()->subDays(6)->toDateString();
    $awalBulan = today()->startOfMonth()->toDateString();
    $awalBulanLalu = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
    $akhirBulanLalu = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Laporan</h1>
        <p class="text-sm text-slate-500">
            {{ \Illuminate\Support\Carbon::parse($dari)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($sampai)->format('d/m/Y') }}
            · transaksi yang dibatalkan tidak dihitung
        </p>
    </x-slot>

    {{-- Filter --}}
    <form method="GET" class="mb-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 sm:grid-cols-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600">Dari tanggal</label>
                <input type="date" name="dari" value="{{ $dari }}" class="{{ $input }}">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600">Sampai tanggal</label>
                <input type="date" name="sampai" value="{{ $sampai }}" class="{{ $input }}">
            </div>
            <div class="flex items-end">
                <button class="w-full rounded-xl bg-slate-800 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Terapkan</button>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <span class="text-xs text-slate-400">Cepat:</span>
            <a href="{{ route('reports.index', ['dari' => $hariIni, 'sampai' => $hariIni]) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">Hari ini</a>
            <a href="{{ route('reports.index', ['dari' => $tujuhHari, 'sampai' => $hariIni]) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">7 hari</a>
            <a href="{{ route('reports.index', ['dari' => $awalBulan, 'sampai' => $hariIni]) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">Bulan ini</a>
            <a href="{{ route('reports.index', ['dari' => $awalBulanLalu, 'sampai' => $akhirBulanLalu]) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">Bulan lalu</a>
        </div>
    </form>

    @if ($tanpaModal > 0)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <b>{{ $tanpaModal }}</b> baris penjualan di periode ini tercatat tanpa harga beli (Rp0), jadi laba bisa terlihat lebih besar dari sebenarnya.
            Isi harga beli saat mencatat stok masuk supaya penjualan berikutnya terhitung benar.
        </div>
    @endif

    {{-- Ringkasan --}}
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-sm text-slate-500">Omzet</div>
            <div class="mt-1 text-2xl font-bold text-slate-900">{{ $rp($omzet) }}</div>
            <div class="text-xs text-slate-500">{{ $jumlah }} transaksi · rata-rata {{ $rp($rata) }}</div>
        </div>
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 shadow-sm">
            <div class="text-sm text-emerald-800">Laba kotor</div>
            <div class="mt-1 text-2xl font-bold text-emerald-700">{{ $rp($laba) }}</div>
            <div class="text-xs text-emerald-800/80">Margin {{ number_format($margin, 1, ',', '.') }}%</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-sm text-slate-500">Modal barang terjual</div>
            <div class="mt-1 text-2xl font-bold text-slate-900">{{ $rp($modal) }}</div>
            <div class="text-xs text-slate-500">Harga beli asli tiap stok yang terjual</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-sm text-slate-500">Transaksi dibatalkan</div>
            <div class="mt-1 text-2xl font-bold {{ $batal > 0 ? 'text-red-600' : 'text-slate-900' }}">{{ $batal }}</div>
            <div class="text-xs text-slate-500">Tidak masuk omzet dan laba</div>
        </div>
    </div>

    <div class="mb-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <div class="text-sm text-slate-500">Nilai stok saat ini</div>
                <div class="mt-1 text-2xl font-bold text-slate-900">{{ $rp($nilaiStok) }}</div>
            </div>
            <div class="text-xs text-slate-500">Stok yang masih ada, dinilai dengan harga beli aslinya. Bukan bagian dari periode di atas.</div>
        </div>
    </div>

    {{-- Metode bayar & kategori --}}
    <div class="mb-4 grid gap-4 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 font-semibold text-slate-900">Per metode bayar</h2>
            <div class="space-y-3">
                @foreach ($metodeLabel as $k => $v)
                    @php $nilai = (float) ($perMetode[$k]->total ?? 0); $pct = $omzet > 0 ? ($nilai / $omzet) * 100 : 0; @endphp
                    <div>
                        <div class="flex items-baseline justify-between text-sm">
                            <span class="font-medium text-slate-700">{{ $v }} <span class="text-xs font-normal text-slate-400">· {{ $perMetode[$k]->jumlah ?? 0 }} transaksi</span></span>
                            <span class="font-semibold text-slate-900">{{ $rp($nilai) }}</span>
                        </div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-emerald-500" style="width: {{ round($pct, 1) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 font-semibold text-slate-900">Per kategori</h2>
            <div class="grid grid-cols-2 gap-3">
                @foreach (['rokok' => 'Rokok', 'sembako' => 'Sembako'] as $k => $v)
                    @php $o = (float) ($perKategori[$k]->omzet ?? 0); $l = (float) ($perKategori[$k]->laba ?? 0); @endphp
                    <div class="rounded-xl bg-slate-50 p-4">
                        <div class="text-sm font-medium text-slate-700">{{ $v }}</div>
                        <div class="mt-1 text-lg font-bold text-slate-900">{{ $rp($o) }}</div>
                        <div class="text-xs text-emerald-700">Laba {{ $rp($l) }}</div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    {{-- Per hari --}}
    <section class="mb-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-3 font-semibold text-slate-900">Per hari</div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Tanggal</th>
                        <th class="px-4 py-3 text-right">Transaksi</th>
                        <th class="px-4 py-3">Omzet</th>
                        <th class="px-4 py-3 text-right">Laba</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($harian as $h)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3">{{ \Illuminate\Support\Carbon::parse($h['tgl'])->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-right">{{ $h['jumlah'] }}</td>
                            <td class="min-w-[12rem] px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $rp($h['omzet']) }}</div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ round(($h['omzet'] / $maxOmzet) * 100, 1) }}%"></div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-emerald-700">{{ $rp($h['laba']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-slate-500">Belum ada penjualan pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Terlaris --}}
    <section class="mb-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
            <div class="font-semibold text-slate-900">Barang terlaris (10 teratas)</div>
            <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs">
                <a href="{{ route('reports.index', array_merge(request()->query(), ['urut' => 'omzet'])) }}"
                   class="rounded-md px-3 py-1 font-medium {{ $urut === 'omzet' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600' }}">Omzet</a>
                <a href="{{ route('reports.index', array_merge(request()->query(), ['urut' => 'qty'])) }}"
                   class="rounded-md px-3 py-1 font-medium {{ $urut === 'qty' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600' }}">Jumlah</a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Produk</th>
                        <th class="px-4 py-3 text-right">Terjual</th>
                        <th class="px-4 py-3 text-right">Omzet</th>
                        <th class="px-4 py-3 text-right">Laba</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($terlaris as $i => $t)
                        <tr>
                            <td class="px-4 py-3 text-slate-400">{{ $i + 1 }}</td>
                            <td class="px-4 py-3 font-medium text-slate-900">{{ $t->nama }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">{{ $fmt($t->qty) }} {{ $t->satuan_dasar }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-slate-900">{{ $rp($t->omzet) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-emerald-700">{{ $rp($t->laba) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Belum ada penjualan pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Stok menipis --}}
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-3 font-semibold text-slate-900">Stok menipis <span class="text-xs font-normal text-slate-400">(kondisi saat ini)</span></div>
        @if ($menipis->isEmpty())
            <div class="px-5 py-6 text-sm text-slate-500">Tidak ada barang yang stoknya menipis.</div>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($menipis as $p)
                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                        <span class="font-medium text-slate-900">{{ $p->nama }}</span>
                        <span class="whitespace-nowrap text-red-600">
                            sisa {{ $fmt($p->stok) }} {{ $p->satuan_dasar }}
                            <span class="text-xs text-slate-400">(batas {{ $fmt($p->stok_minimum) }})</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-app-layout>