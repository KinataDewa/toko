@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $metodeLabel = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer'];
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20';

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
        <form method="GET" class="mb-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Dari tanggal</label>
                    <input type="date" name="dari" value="{{ $dari }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Sampai tanggal</label>
                    <input type="date" name="sampai" value="{{ $sampai }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Metode bayar</label>
                    <select name="metode" class="{{ $input }}">
                        <option value="">Semua</option>
                        @foreach ($metodeLabel as $k => $v)
                            <option value="{{ $k }}" @selected(request('metode') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-600">No. invoice</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="mis. INV-261208" class="{{ $input }}">
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button class="rounded-xl bg-slate-800 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Terapkan</button>
                <span class="mx-1 text-xs text-slate-400">Cepat:</span>
                <a href="{{ route('sales.index', ['dari' => $hariIni, 'sampai' => $hariIni]) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">Hari ini</a>
                <a href="{{ route('sales.index', ['dari' => $tujuhHari, 'sampai' => $hariIni]) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">7 hari</a>
                <a href="{{ route('sales.index', ['dari' => $awalBulan, 'sampai' => $hariIni]) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">Bulan ini</a>
            </div>
        </form>
    @endif

    {{-- Ringkasan --}}
    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:col-span-2">
            <div class="text-xs text-slate-500">Omzet (tanpa yang batal)</div>
            <div class="mt-1 text-2xl font-bold text-slate-900">{{ $rp($omzet) }}</div>
            <div class="text-xs text-slate-500">{{ $jumlah }} transaksi</div>
        </div>
        @foreach ($metodeLabel as $k => $v)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-xs text-slate-500">{{ $v }}</div>
                <div class="mt-1 text-lg font-semibold text-slate-900">{{ $rp($perMetode[$k]->total ?? 0) }}</div>
                <div class="text-xs text-slate-500">{{ $perMetode[$k]->jumlah ?? 0 }} transaksi</div>
            </div>
        @endforeach
    </div>

    {{-- Daftar --}}
    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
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
                @forelse ($sales as $s)
                    @php $batal = $s->status === 'batal'; @endphp
                    <tr class="{{ $batal ? 'bg-slate-50 text-slate-400' : '' }}">
                        <td class="whitespace-nowrap px-4 py-3">
                            <a href="{{ route('sales.receipt', $s) }}" class="font-medium {{ $batal ? 'text-slate-500' : 'text-emerald-700' }} hover:underline">{{ $s->invoice }}</a>
                            <div class="text-xs text-slate-400">{{ $s->items_count }} barang</div>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $s->created_at->format('d/m/Y H:i') }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $s->user?->name ?? '-' }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $metodeLabel[$s->metode_bayar] ?? $s->metode_bayar }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ $batal ? 'line-through' : 'text-slate-900' }}">{{ $rp($s->total) }}</td>
                        <td class="px-4 py-3">
                            @if ($batal)
                                <span class="rounded-md bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">Batal</span>
                                @if ($s->catatan)
                                    <div class="mt-1 max-w-[14rem] text-xs text-slate-500">{{ $s->catatan }}</div>
                                @endif
                            @else
                                <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Selesai</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('sales.receipt', $s) }}" class="rounded-lg px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100">Struk</a>
                            @if ($isOwner && ! $batal)
                                <form method="POST" action="{{ route('sales.cancel', $s) }}" class="inline"
                                      onsubmit="const r = prompt('Batalkan {{ $s->invoice }}? Stok akan dikembalikan.\n\nAlasan (boleh kosong):'); if (r === null) { return false; } this.catatan.value = r; return true;">
                                    @csrf
                                    <input type="hidden" name="catatan" value="">
                                    <button type="submit" class="rounded-lg px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">Batalkan</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-500">Belum ada transaksi pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-5">{{ $sales->links() }}</div>
</x-app-layout>