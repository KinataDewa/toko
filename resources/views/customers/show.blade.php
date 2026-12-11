@php
    $rp = fn ($n) => 'Rp' . number_format((float) $n, 0, ',', '.');
    $isOwner = auth()->user()->role === 'owner';
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:ring-blue-700';
    $metodeLabel = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer'];
    $limit = $customer->limit_kasbon;
@endphp
<x-app-layout>
    <div x-data="{ open: {{ $errors->has('jumlah') || $errors->has('metode') ? 'true' : 'false' }}, jumlah: '{{ old('jumlah') }}' }"
         class="space-y-5">

        <div>
            <a href="{{ route('customers.index') }}" class="text-sm font-medium text-blue-800 hover:underline">← Pelanggan</a>
        </div>

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-bold text-slate-900">{{ $customer->nama }}</h1>
                    <span class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-xs font-semibold text-slate-600">{{ $customer->kode }}</span>
                    @unless ($customer->aktif)
                        <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[11px] font-semibold text-slate-600">Nonaktif</span>
                    @endunless
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $customer->telepon ?: 'Tanpa nomor HP' }}@if ($customer->alamat) · {{ $customer->alamat }}@endif
                </p>
            </div>
            <div class="flex items-center gap-2">
                @if ($isOwner)
                    <a href="{{ route('customers.edit', $customer) }}"
                       class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-50">Edit</a>
                @endif
                <button type="button" @click="open = true" @disabled($utang <= 0)
                        class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-slate-300">
                    Terima pembayaran
                </button>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
        @endif

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-sm text-slate-500">Sisa utang</div>
                <div class="mt-1 text-2xl font-bold {{ $utang > 0 ? 'text-amber-600' : 'text-emerald-700' }}">{{ $rp($utang) }}</div>
                <div class="mt-0.5 text-xs text-slate-500">gabungan semua transaksi kasbon</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-sm text-slate-500">Limit kasbon</div>
                @if ($limit !== null)
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ $rp($limit) }}</div>
                    @if ($utang > (float) $limit)
                        <div class="mt-0.5 text-xs font-medium text-red-600">Utang melewati limit</div>
                    @else
                        <div class="mt-0.5 text-xs text-slate-500">sisa limit {{ $rp((float) $limit - $utang) }}</div>
                    @endif
                @else
                    <div class="mt-1 text-2xl font-bold text-slate-900">Tanpa batas</div>
                @endif
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-sm text-slate-500">Transaksi kasbon</div>
                <div class="mt-1 text-2xl font-bold text-slate-900">{{ $sales->count() }}</div>
                <div class="mt-0.5 text-xs text-slate-500">50 terakhir</div>
            </div>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-4 py-3.5 text-base font-semibold text-slate-900 sm:px-5">Transaksi kasbon</div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5">Waktu</th>
                            <th class="px-4 py-2.5">Struk</th>
                            <th class="px-4 py-2.5 text-right">Total</th>
                            <th class="px-4 py-2.5 text-right">Uang muka</th>
                            <th class="px-4 py-2.5 text-right">Sisa</th>
                            <th class="px-4 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($sales as $s)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $s->created_at->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <a href="{{ route('sales.receipt', $s) }}" class="font-medium text-blue-800 hover:underline">{{ $s->invoice }}</a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">{{ $rp($s->total) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">{{ $rp($s->bayar) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ (float) $s->piutang > 0 ? 'text-amber-600' : 'text-slate-400' }}">{{ $rp($s->piutang) }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($s->status === 'batal')
                                        <span class="font-medium text-red-600">Batal</span>
                                    @elseif ((float) $s->piutang > 0)
                                        <span class="font-medium text-amber-600">Belum lunas</span>
                                    @else
                                        <span class="font-medium text-emerald-700">Lunas</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Belum ada transaksi kasbon.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-4 py-3.5 text-base font-semibold text-slate-900 sm:px-5">Pembayaran utang</div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5">Waktu</th>
                            <th class="px-4 py-2.5 text-right">Jumlah</th>
                            <th class="px-4 py-2.5">Metode</th>
                            <th class="px-4 py-2.5">Diterima oleh</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($payments as $p)
                            <tr class="{{ $p->status === 'batal' ? 'text-slate-400' : '' }}">
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $p->created_at->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ $p->status === 'batal' ? 'line-through' : 'text-emerald-700' }}">{{ $rp($p->jumlah) }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $metodeLabel[$p->metode] ?? $p->metode }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $p->user?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($p->status === 'batal')
                                        <span class="font-medium text-red-600">Dibatalkan</span>
                                    @else
                                        <span class="font-medium text-emerald-700">Selesai</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @if ($isOwner && $p->status === 'selesai')
                                        <form method="POST" action="{{ route('customers.payment.cancel', $p) }}"
                                              onsubmit="return confirm('Batalkan pembayaran ini? Utangnya dikembalikan.')">
                                            @csrf
                                            <button type="submit" class="rounded-lg px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50">Batalkan</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Belum ada pembayaran.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Popup terima pembayaran --}}
        <div x-cloak x-show="open" x-transition.opacity
             class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4"
             @click.self="open = false" @keydown.escape.window="open = false">
            <form method="POST" action="{{ route('customers.pay', $customer) }}"
                  class="w-full space-y-4 rounded-t-3xl bg-white p-5 shadow-2xl sm:max-w-md sm:rounded-3xl" @click.stop>
                @csrf
                <div>
                    <div class="text-base font-bold text-slate-900">Terima pembayaran</div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $customer->nama }} · sisa utang <b class="text-amber-600">{{ $rp($utang) }}</b>.
                        Dilunasi dari transaksi yang paling lama.
                    </p>
                </div>

                <div>
                    <div class="mb-1.5 flex items-center justify-between">
                        <label for="jumlah" class="text-sm font-medium text-slate-700">Jumlah dibayar</label>
                        <button type="button" @click="jumlah = {{ round($utang, 2) }}" class="text-sm font-medium text-blue-800 hover:underline">Lunasi semua</button>
                    </div>
                    <input id="jumlah" name="jumlah" type="number" min="1" step="any" inputmode="decimal" required
                           x-model="jumlah" class="{{ $input }}">
                    @error('jumlah') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="metode" class="mb-1.5 block text-sm font-medium text-slate-700">Metode</label>
                    <select id="metode" name="metode" class="{{ $input }}">
                        @foreach ($metodeLabel as $val => $label)
                            <option value="{{ $val }}" @selected(old('metode', 'tunai') === $val)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="catatan" class="mb-1.5 block text-sm font-medium text-slate-700">Catatan <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                    <input id="catatan" name="catatan" type="text" maxlength="255" value="{{ old('catatan') }}" class="{{ $input }}">
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <button type="button" @click="open = false"
                            class="rounded-xl px-4 py-3 text-sm font-medium text-slate-600 ring-1 ring-slate-300 transition hover:bg-slate-50">Batal</button>
                    <button type="submit"
                            class="rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-emerald-700">Simpan pembayaran</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>