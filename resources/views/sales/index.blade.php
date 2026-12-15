@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $metodeLabel = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer', 'kasbon' => 'Kasbon'];
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15';
    $chip = 'rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-blue-50 hover:text-blue-800';

    $hariIni = today()->toDateString();
    $tujuhHari = today()->subDays(6)->toDateString();
    $awalBulan = today()->startOfMonth()->toDateString();
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Riwayat transaksi</h1>
        <p class="text-sm text-slate-500">
            @if ($isOwner)
                Semua transaksi toko. Atur tanggal dan filter di bawah.
            @else
                Transaksimu hari ini.
            @endif
        </p>
    </x-slot>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-disc space-y-0.5 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Filter (pemilik) --}}
    @if ($isOwner)
        <form method="GET" class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Dari tanggal</label>
                    <input type="date" name="dari" value="{{ $dari }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Sampai tanggal</label>
                    <input type="date" name="sampai" value="{{ $sampai }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Metode bayar</label>
                    <select name="metode" class="{{ $input }}">
                        <option value="">Semua</option>
                        @foreach ($metodeLabel as $k => $v)
                            <option value="{{ $k }}" @selected(request('metode') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-slate-700">No. invoice</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="mis. INV-261208" class="{{ $input }}">
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <button class="rounded-xl bg-blue-800 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">Terapkan</button>
                <span class="ml-2 text-sm text-slate-500">Cepat:</span>
                <a href="{{ route('sales.index', ['dari' => $hariIni, 'sampai' => $hariIni]) }}" class="{{ $chip }}">Hari ini</a>
                <a href="{{ route('sales.index', ['dari' => $tujuhHari, 'sampai' => $hariIni]) }}" class="{{ $chip }}">7 hari</a>
                <a href="{{ route('sales.index', ['dari' => $awalBulan, 'sampai' => $hariIni]) }}" class="{{ $chip }}">Bulan ini</a>
            </div>
        </form>
    @endif

    {{-- Ringkasan --}}
    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-6">
        <div class="col-span-2 rounded-2xl border border-blue-900 bg-blue-900 p-4 text-white shadow-sm sm:p-5">
            <div class="text-sm font-medium text-blue-100">Omzet (tanpa yang batal)</div>
            <div class="mt-1 text-2xl font-bold tracking-tight">{{ $rp($omzet) }}</div>
            <div class="mt-0.5 text-xs text-blue-200">{{ $jumlah }} transaksi</div>
        </div>
        @foreach ($metodeLabel as $k => $v)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-sm font-medium text-slate-500">{{ $v }}</div>
                <div class="mt-1 text-lg font-bold text-slate-900">{{ $rp($perMetode[$k]->total ?? 0) }}</div>
                <div class="text-xs text-slate-500">{{ $perMetode[$k]->jumlah ?? 0 }} transaksi</div>
            </div>
        @endforeach
    </div>

    @if ($sales->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">
            Belum ada transaksi pada periode ini.
        </div>
    @else
        {{-- HP: kartu --}}
        <div class="space-y-3 md:hidden">
            @foreach ($sales as $s)
                @php $batal = $s->status === 'batal'; $kasbon = $s->metode_bayar === 'kasbon'; @endphp
                <div class="rounded-2xl border bg-white p-4 shadow-sm {{ $batal ? 'border-slate-200 bg-slate-50' : 'border-slate-200' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('sales.receipt', $s) }}" class="font-semibold {{ $batal ? 'text-slate-500' : 'text-blue-800' }}">{{ $s->invoice }}</a>
                            <div class="text-xs text-slate-500">
                                {{ $s->created_at->format('d/m/Y H:i') }} · {{ $s->user?->name ?? '-' }}
                            </div>
                            @if ($kasbon && $s->customer)
                                <div class="mt-0.5 text-xs font-medium text-slate-600">Pelanggan: {{ $s->customer->nama }}</div>
                            @endif
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="font-bold {{ $batal ? 'text-slate-400 line-through' : 'text-slate-900' }}">{{ $rp($s->total) }}</div>
                            <div class="text-xs text-slate-500">{{ $metodeLabel[$s->metode_bayar] ?? $s->metode_bayar }} · {{ $s->items_count }} barang</div>
                        </div>
                    </div>
                    <div class="mt-3 flex items-center justify-between gap-2">
                        @if ($batal)
                            <div>
                                <span class="rounded-md bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">Batal</span>
                                @if ($s->catatan)
                                    <div class="mt-1 text-xs text-slate-500">{{ $s->catatan }}</div>
                                @endif
                            </div>
                        @elseif ($kasbon && $s->piutang > 0)
                            <span class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700">Belum lunas · sisa {{ $rp($s->piutang) }}</span>
                        @elseif ($kasbon)
                            <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Kasbon lunas</span>
                        @else
                            <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Selesai</span>
                        @endif
                        <div class="flex items-center gap-1">
                            <a href="{{ route('sales.receipt', $s) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium text-blue-800 hover:bg-blue-50">Struk</a>
                            @if ($isOwner && ! $batal)
                                <form method="POST" action="{{ route('sales.cancel', $s) }}"
                                      onsubmit="const r = prompt('Batalkan {{ $s->invoice }}? Stok akan dikembalikan.\n\nAlasan (boleh kosong):'); if (r === null) { return false; } this.catatan.value = r; return true;">
                                    @csrf
                                    <input type="hidden" name="catatan" value="">
                                    <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50">Batalkan</button>
                                </form>
                            @endif
                            @if ($isSuperAdmin)
                                <a href="{{ route('sales.edit', $s) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium text-purple-700 hover:bg-purple-50">Edit</a>
                                <form method="POST" action="{{ route('sales.destroy', $s) }}"
                                      onsubmit="return confirm('HAPUS PERMANEN transaksi {{ $s->invoice }}?{{ $batal ? '' : ' Stok barang akan dikembalikan.' }} Data tidak bisa dipulihkan.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-100">Hapus</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Tablet dan laptop: tabel --}}
        <div class="hidden overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Invoice</th>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Kasir</th>
                        <th class="px-4 py-3">Metode</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($sales as $s)
                        @php $batal = $s->status === 'batal'; $kasbon = $s->metode_bayar === 'kasbon'; @endphp
                        <tr class="{{ $batal ? 'bg-slate-50 text-slate-400' : 'text-slate-700 hover:bg-slate-50/60' }}">
                            <td class="whitespace-nowrap px-4 py-3">
                                <a href="{{ route('sales.receipt', $s) }}" class="font-semibold {{ $batal ? 'text-slate-500' : 'text-blue-800' }} hover:underline">{{ $s->invoice }}</a>
                                <div class="text-xs text-slate-500">{{ $s->items_count }} barang</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $s->created_at->format('d/m/Y H:i') }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $s->user?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                {{ $metodeLabel[$s->metode_bayar] ?? $s->metode_bayar }}
                                @if ($kasbon && $s->customer)
                                    <div class="text-xs text-slate-500">{{ $s->customer->nama }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ $batal ? 'line-through' : 'text-slate-900' }}">{{ $rp($s->total) }}</td>
                            <td class="px-4 py-3">
                                @if ($batal)
                                    <span class="rounded-md bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">Batal</span>
                                    @if ($s->catatan)
                                        <div class="mt-1 max-w-[14rem] text-xs text-slate-500">{{ $s->catatan }}</div>
                                    @endif
                                @elseif ($kasbon && $s->piutang > 0)
                                    <span class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700">Belum lunas</span>
                                    <div class="mt-1 text-xs text-slate-500">sisa {{ $rp($s->piutang) }}</div>
                                @elseif ($kasbon)
                                    <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Kasbon lunas</span>
                                @else
                                    <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Selesai</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('sales.receipt', $s) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium text-blue-800 hover:bg-blue-50">Struk</a>
                                @if ($isOwner && ! $batal)
                                    <form method="POST" action="{{ route('sales.cancel', $s) }}" class="inline"
                                          onsubmit="const r = prompt('Batalkan {{ $s->invoice }}? Stok akan dikembalikan.\n\nAlasan (boleh kosong):'); if (r === null) { return false; } this.catatan.value = r; return true;">
                                        @csrf
                                        <input type="hidden" name="catatan" value="">
                                        <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50">Batalkan</button>
                                    </form>
                                @endif
                                @if ($isSuperAdmin)
                                    <a href="{{ route('sales.edit', $s) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium text-purple-700 hover:bg-purple-50">Edit</a>
                                    <form method="POST" action="{{ route('sales.destroy', $s) }}" class="inline"
                                          onsubmit="return confirm('HAPUS PERMANEN transaksi {{ $s->invoice }}?{{ $batal ? '' : ' Stok barang akan dikembalikan.' }} Data tidak bisa dipulihkan.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-100">Hapus</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="mt-5">{{ $sales->links() }}</div>
</x-app-layout>