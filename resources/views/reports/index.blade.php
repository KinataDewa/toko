@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ',');
    $metodeLabel = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer', 'kasbon' => 'Kasbon'];
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15';
    $chip = 'rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-blue-50 hover:text-blue-800';

    $modal = $omzet - $laba;
    $margin = $omzet > 0 ? ($laba / $omzet) * 100 : 0;
    $rata = $jumlah > 0 ? $omzet / $jumlah : 0;

    $hariIni = today()->toDateString();
    $tujuhHari = today()->subDays(6)->toDateString();
    $awalBulan = today()->startOfMonth()->toDateString();
    $awalBulanLalu = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
    $akhirBulanLalu = now()->subMonthNoOverflow()->endOfMonth()->toDateString();

    // data grafik: urut dari lama ke baru, maksimal 31 hari terakhir
    $grafik = $harian->sortBy('tgl')->values()->slice(-31)->values();
    $maxGrafik = max(1, (float) $grafik->max('omzet'));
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
    <form method="GET" class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
            <div class="grid flex-1 grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Dari</label>
                    <input type="date" name="dari" value="{{ $dari }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Sampai</label>
                    <input type="date" name="sampai" value="{{ $sampai }}" class="{{ $input }}">
                </div>
            </div>
            <button class="rounded-xl bg-blue-800 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">Terapkan</button>
            <div class="flex flex-wrap items-center gap-2 lg:ml-2">
                <a href="{{ route('reports.index', ['dari' => $hariIni, 'sampai' => $hariIni]) }}" class="{{ $chip }}">Hari ini</a>
                <a href="{{ route('reports.index', ['dari' => $tujuhHari, 'sampai' => $hariIni]) }}" class="{{ $chip }}">7 hari</a>
                <a href="{{ route('reports.index', ['dari' => $awalBulan, 'sampai' => $hariIni]) }}" class="{{ $chip }}">Bulan ini</a>
                <a href="{{ route('reports.index', ['dari' => $awalBulanLalu, 'sampai' => $akhirBulanLalu]) }}" class="{{ $chip }}">Bulan lalu</a>
            </div>
        </div>
    </form>

    @if ($tanpaModal > 0)
        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <b>{{ $tanpaModal }}</b> baris penjualan di periode ini tercatat tanpa harga beli (Rp0), jadi laba bisa terlihat lebih besar dari sebenarnya.
            Isi harga beli saat mencatat stok masuk supaya penjualan berikutnya terhitung benar.
        </div>
    @endif

    {{-- Ringkasan --}}
    <div class="mb-5 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="text-sm font-medium text-slate-500">Omzet</div>
            <div class="mt-1 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $rp($omzet) }}</div>
            <div class="mt-0.5 text-xs text-slate-500">{{ $jumlah }} transaksi · rata-rata {{ $rp($rata) }}</div>
        </div>
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm sm:p-5">
            <div class="text-sm font-medium text-emerald-800">Laba kotor</div>
            <div class="mt-1 text-xl font-bold tracking-tight text-emerald-700 sm:text-2xl">{{ $rp($laba) }}</div>
            <div class="mt-0.5 text-xs text-emerald-800/80">Margin {{ number_format($margin, 1, ',', '.') }}%</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="text-sm font-medium text-slate-500">Modal barang terjual</div>
            <div class="mt-1 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $rp($modal) }}</div>
            <div class="mt-0.5 text-xs text-slate-500">Harga beli asli tiap stok yang terjual</div>
        </div>
        <div class="rounded-2xl border p-4 shadow-sm sm:p-5 {{ $batal > 0 ? 'border-red-200 bg-red-50' : 'border-slate-200 bg-white' }}">
            <div class="text-sm font-medium {{ $batal > 0 ? 'text-red-700' : 'text-slate-500' }}">Transaksi dibatalkan</div>
            <div class="mt-1 text-xl font-bold tracking-tight sm:text-2xl {{ $batal > 0 ? 'text-red-600' : 'text-slate-900' }}">{{ $batal }}</div>
            <div class="mt-0.5 text-xs text-slate-500">Tidak masuk omzet dan laba</div>
        </div>
    </div>

    {{-- Kasbon dan uang masuk --}}
    <section class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-slate-900">Kasbon dan uang masuk</h2>
            <a href="{{ route('customers.index', ['filter' => 'utang']) }}" class="text-sm font-medium text-blue-800 hover:underline">Lihat pelanggan berutang</a>
        </div>
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <div class="text-xs font-medium text-slate-500">Uang masuk periode ini</div>
                <div class="mt-1 text-lg font-bold text-emerald-700">{{ $rp($uangMasuk) }}</div>
                <div class="mt-0.5 text-xs text-slate-500">Penjualan lunas, uang muka, dan cicilan</div>
            </div>
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <div class="text-xs font-medium text-slate-500">Kasbon baru periode ini</div>
                <div class="mt-1 text-lg font-bold text-amber-600">{{ $rp($kasbonBaru) }}</div>
                <div class="mt-0.5 text-xs text-slate-500">Belanja dikurangi uang muka</div>
            </div>
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <div class="text-xs font-medium text-slate-500">Cicilan kasbon diterima</div>
                <div class="mt-1 text-lg font-bold text-emerald-700">{{ $rp($cicilanDiterima) }}</div>
                <div class="mt-0.5 text-xs text-slate-500">Pembayaran utang pada periode ini</div>
            </div>
            <div class="rounded-xl bg-amber-50 px-4 py-3 ring-1 ring-amber-200">
                <div class="text-xs font-medium text-amber-800">Piutang beredar (saat ini)</div>
                <div class="mt-1 text-lg font-bold text-amber-700">{{ $rp($piutangBeredar) }}</div>
                <div class="mt-0.5 text-xs text-amber-800/80">Utang pelanggan yang belum dibayar</div>
            </div>
        </div>
        <p class="mt-3 text-xs text-slate-500">Omzet dan laba dihitung saat barang keluar, termasuk yang dikasbonkan. Uang masuk menunjukkan uang yang benar-benar diterima.</p>
    </section>

    {{-- Grafik per hari --}}
    <section class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-slate-900">Omzet dan laba per hari</h2>
            <div class="flex items-center gap-4 text-xs text-slate-600">
                <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-blue-800"></span>Omzet</span>
                <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></span>Laba</span>
            </div>
        </div>

        @if ($grafik->isEmpty())
            <div class="py-10 text-center text-sm text-slate-500">Belum ada penjualan pada periode ini.</div>
        @else
            <div class="overflow-x-auto">
                <div class="flex h-52 items-end gap-2 border-b border-slate-200 pb-0.5" style="min-width: {{ max(320, $grafik->count() * 44) }}px">
                    @foreach ($grafik as $g)
                        @php
                            $tinggiO = max(2, round(($g['omzet'] / $maxGrafik) * 100, 1));
                            $tinggiL = $g['laba'] > 0 ? max(2, round(($g['laba'] / $maxGrafik) * 100, 1)) : 0;
                        @endphp
                        <div class="flex h-full flex-1 items-end justify-center gap-1"
                             title="{{ \Illuminate\Support\Carbon::parse($g['tgl'])->format('d/m/Y') }} · Omzet {{ $rp($g['omzet']) }} · Laba {{ $rp($g['laba']) }}">
                            <div class="w-full max-w-[1.25rem] rounded-t bg-blue-800" style="height: {{ $tinggiO }}%"></div>
                            <div class="w-full max-w-[1.25rem] rounded-t bg-emerald-500" style="height: {{ $tinggiL }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex gap-2" style="min-width: {{ max(320, $grafik->count() * 44) }}px">
                    @foreach ($grafik as $g)
                        <div class="flex-1 text-center text-xs text-slate-500">{{ \Illuminate\Support\Carbon::parse($g['tgl'])->format('d/m') }}</div>
                    @endforeach
                </div>
            </div>
            @if ($harian->count() > 31)
                <p class="mt-3 text-xs text-slate-500">Grafik menampilkan 31 hari terakhir dari periode. Rincian lengkap ada di tabel Rincian per hari di bawah.</p>
            @endif
        @endif
    </section>

    {{-- Metode bayar, kategori, nilai stok --}}
    <div class="mb-5 grid gap-4 lg:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <h2 class="mb-4 text-base font-semibold text-slate-900">Per metode bayar</h2>
            <div class="space-y-4">
                @foreach ($metodeLabel as $k => $v)
                    @php $nilai = (float) ($perMetode[$k]->total ?? 0); $pct = $omzet > 0 ? ($nilai / $omzet) * 100 : 0; @endphp
                    <div>
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="font-medium text-slate-800">{{ $v }} <span class="text-xs font-normal text-slate-500">· {{ $perMetode[$k]->jumlah ?? 0 }}x</span></span>
                            <span class="font-semibold text-slate-900">{{ $rp($nilai) }}</span>
                        </div>
                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full {{ $k === 'kasbon' ? 'bg-amber-500' : 'bg-blue-800' }}" style="width: {{ round($pct, 1) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <h2 class="mb-4 text-base font-semibold text-slate-900">Per kategori</h2>
            <div class="space-y-3">
                @foreach (['rokok' => ['Rokok', 'bg-amber-400'], 'sembako' => ['Sembako', 'bg-slate-400']] as $k => [$v, $dot])
                    @php $o = (float) ($perKategori[$k]->omzet ?? 0); $l = (float) ($perKategori[$k]->laba ?? 0); @endphp
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3">
                        <div>
                            <div class="flex items-center gap-2 text-sm font-medium text-slate-700">
                                <span class="h-2 w-2 rounded-full {{ $dot }}"></span>{{ $v }}
                            </div>
                            <div class="mt-0.5 text-lg font-bold text-slate-900">{{ $rp($o) }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs text-slate-500">Laba</div>
                            <div class="text-sm font-semibold text-emerald-700">{{ $rp($l) }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="flex flex-col justify-between rounded-2xl border border-blue-900 bg-blue-900 p-4 text-white shadow-sm sm:p-5">
            <div>
                <h2 class="text-base font-semibold text-blue-100">Nilai stok saat ini</h2>
                <div class="mt-3 text-3xl font-bold tracking-tight">{{ $rp($nilaiStok) }}</div>
            </div>
            <p class="mt-4 text-xs leading-relaxed text-blue-200">Stok yang masih ada, dinilai dengan harga beli aslinya. Bukan bagian dari periode yang dipilih.</p>
        </section>
    </div>

    {{-- Terlaris & stok menipis --}}
    <div class="mb-5 grid gap-4 lg:grid-cols-3">
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 sm:px-5">
                <div class="text-base font-semibold text-slate-900">Barang terlaris (10 teratas)</div>
                <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs">
                    <a href="{{ route('reports.index', array_merge(request()->query(), ['urut' => 'omzet'])) }}"
                       class="rounded-md px-3 py-1.5 font-medium transition {{ $urut === 'omzet' ? 'bg-blue-800 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">Omzet</a>
                    <a href="{{ route('reports.index', array_merge(request()->query(), ['urut' => 'qty'])) }}"
                       class="rounded-md px-3 py-1.5 font-medium transition {{ $urut === 'qty' ? 'bg-blue-800 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">Jumlah</a>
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
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-4 py-3">
                                    <span class="grid h-6 w-6 place-items-center rounded-full text-xs font-semibold {{ $i < 3 ? 'bg-blue-800 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $i + 1 }}</span>
                                </td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $t->nama }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-slate-700">{{ $fmt($t->qty) }} {{ $t->satuan_dasar }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-slate-900">{{ $rp($t->omzet) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-emerald-700">{{ $rp($t->laba) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Belum ada penjualan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-white shadow-sm {{ $menipis->isEmpty() ? 'border-slate-200' : 'border-red-200' }}">
            <div class="border-b border-slate-100 px-4 py-3.5 text-base font-semibold text-slate-900 sm:px-5">
                Stok menipis <span class="text-xs font-normal text-slate-500">(saat ini)</span>
            </div>
            @if ($menipis->isEmpty())
                <div class="px-4 py-6 text-sm text-slate-500 sm:px-5">Tidak ada barang yang stoknya menipis.</div>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($menipis as $p)
                        <li class="px-4 py-3 text-sm sm:px-5">
                            <div class="font-medium text-slate-900">{{ $p->nama }}</div>
                            <div class="text-red-600">
                                sisa {{ $fmt($p->stok) }} {{ $p->satuan_dasar }}
                                <span class="text-xs text-slate-500">(batas {{ $fmt($p->stok_minimum) }})</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    {{-- Rincian per hari --}}
    <details class="group overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3.5 text-base font-semibold text-slate-900 sm:px-5">
            Rincian per hari
            <span class="text-sm font-medium text-blue-800 group-open:hidden">Tampilkan</span>
            <span class="hidden text-sm font-medium text-blue-800 group-open:inline">Sembunyikan</span>
        </summary>
        <div class="overflow-x-auto border-t border-slate-100">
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
                        <tr class="hover:bg-slate-50/60">
                            <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-800">{{ \Illuminate\Support\Carbon::parse($h['tgl'])->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-right text-slate-700">{{ $h['jumlah'] }}</td>
                            <td class="min-w-[12rem] px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $rp($h['omzet']) }}</div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full bg-blue-800" style="width: {{ round(($h['omzet'] / $maxOmzet) * 100, 1) }}%"></div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-emerald-700">{{ $rp($h['laba']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-slate-500">Belum ada penjualan pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </details>
</x-app-layout>