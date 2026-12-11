@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $isOwner = auth()->user()->role === 'owner';
    $isKasbon = $filter === 'utang';
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:ring-blue-700';
    $tab = fn ($on) => $on
        ? 'bg-blue-800 text-white shadow-sm'
        : 'text-slate-600 hover:text-slate-900';
@endphp
<x-app-layout>
    <div class="space-y-5">

        {{-- Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900">{{ $isKasbon ? 'Daftar kasbon' : 'Pelanggan' }}</h1>
                <p class="text-sm text-slate-500">
                    {{ $isKasbon ? 'Pelanggan yang masih punya sisa utang kasbon.' : 'Daftar pelanggan toko.' }}
                </p>
            </div>
            @if ($isOwner)
                <a href="{{ route('customers.create') }}"
                   class="rounded-xl bg-blue-800 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">+ Tambah pelanggan</a>
            @endif
        </div>

        {{-- Pesan --}}
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if (session('peringatan'))
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">{{ session('peringatan') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
        @endif

        {{-- Tab + pencarian --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-xl bg-slate-200/70 p-1 text-sm">
                <a href="{{ route('customers.index', ['q' => $q, 'filter' => 'semua']) }}"
                   class="rounded-lg px-4 py-1.5 font-medium transition {{ $tab(! $isKasbon) }}">Pelanggan</a>
                <a href="{{ route('customers.index', ['q' => $q, 'filter' => 'utang']) }}"
                   class="rounded-lg px-4 py-1.5 font-medium transition {{ $tab($isKasbon) }}">Daftar kasbon</a>
            </div>

            <form method="GET" action="{{ route('customers.index') }}" class="flex w-full items-center gap-2 sm:w-auto">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <input type="search" name="q" value="{{ $q }}" placeholder="Cari kode, nama, atau nomor HP"
                       class="{{ $input }} sm:w-80">
                <button type="submit" class="rounded-xl bg-blue-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900">Cari</button>
            </form>
        </div>

        {{-- Ringkasan: hanya di Daftar kasbon --}}
        @if ($isKasbon)
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="text-sm text-slate-500">Total piutang</div>
                    <div class="mt-1 text-2xl font-bold text-amber-600">{{ $rp($totalPiutang) }}</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="text-sm text-slate-500">Pelanggan berutang</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ $jumlahBerutang }}</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="text-sm text-slate-500">Semua pelanggan</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ $jumlahSemua }}</div>
                </div>
            </div>
        @endif

        {{-- Tabel --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            @if ($customers->isEmpty())
                <div class="px-6 py-12 text-center">
                    <div class="font-medium text-slate-700">
                        {{ $isKasbon ? 'Tidak ada pelanggan yang berutang' : 'Belum ada pelanggan' . ($q !== '' ? ' yang cocok' : '') }}
                    </div>
                    <div class="mt-1 text-sm text-slate-500">Pelanggan juga masuk otomatis saat kasir mencatat kasbon.</div>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Pelanggan</th>
                                <th class="px-4 py-3">Kode</th>
                                <th class="px-4 py-3">No. HP</th>
                                @if ($isKasbon)
                                    <th class="px-4 py-3 text-right">Sisa utang</th>
                                    <th class="px-4 py-3 text-right">Limit</th>
                                @endif
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($customers as $c)
                                @php
                                    $utang = (float) $c->utang;
                                    $punyaRiwayat = $c->sales_count > 0 || $c->payments_count > 0;
                                @endphp
                                <tr class="{{ $c->aktif ? 'hover:bg-slate-50' : 'bg-slate-50 opacity-70' }}">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('customers.show', $c) }}" class="flex items-center gap-3">
                                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-blue-100 text-sm font-semibold text-blue-800">
                                                {{ mb_strtoupper(mb_substr($c->nama, 0, 1)) }}
                                            </span>
                                            <span class="font-semibold text-slate-900">{{ $c->nama }}</span>
                                            @unless ($c->aktif)
                                                <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[11px] font-semibold text-slate-600">Nonaktif</span>
                                            @endunless
                                        </a>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-slate-600">{{ $c->kode }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $c->telepon ?: '-' }}</td>

                                    @if ($isKasbon)
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            @if ($utang > 0)
                                                <span class="font-bold text-amber-600">{{ $rp($utang) }}</span>
                                            @else
                                                <span class="font-medium text-emerald-700">Lunas</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right text-slate-500">
                                            {{ $c->limit_kasbon !== null ? $rp($c->limit_kasbon) : '-' }}
                                        </td>
                                    @endif

                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="flex items-center justify-end gap-1">
                                            <a href="{{ route('customers.show', $c) }}"
                                               class="rounded-lg px-3 py-1.5 font-medium text-blue-800 hover:bg-blue-50">Lihat</a>
                                            @if ($isOwner)
                                                <a href="{{ route('customers.edit', $c) }}"
                                                   class="rounded-lg px-3 py-1.5 font-medium text-blue-800 hover:bg-blue-50">Edit</a>
                                                @if (! $punyaRiwayat)
                                                    <form method="POST" action="{{ route('customers.destroy', $c) }}"
                                                          onsubmit="return confirm('Hapus {{ $c->kode }} ({{ e($c->nama) }})? Tindakan ini tidak bisa dibatalkan.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="rounded-lg px-3 py-1.5 font-medium text-red-600 hover:bg-red-50">Hapus</button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('customers.toggle', $c) }}"
                                                          onsubmit="return confirm('{{ $c->aktif ? 'Nonaktifkan' : 'Aktifkan kembali' }} pelanggan ini?')">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit"
                                                                class="rounded-lg px-3 py-1.5 font-medium {{ $c->aktif ? 'text-red-600 hover:bg-red-50' : 'text-emerald-600 hover:bg-emerald-50' }}">
                                                            {{ $c->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                                        </button>
                                                    </form>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div>{{ $customers->links() }}</div>
    </div>
</x-app-layout>