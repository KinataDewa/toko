@php
    $edit = $customer !== null;
    $input = 'block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:ring-blue-700';
    $label = 'mb-1.5 block text-sm font-medium text-slate-700';
@endphp
<x-app-layout>
    <div class="mx-auto max-w-2xl space-y-5">
        <div>
            <a href="{{ route('customers.index') }}" class="text-sm font-medium text-blue-800 hover:underline">← Pelanggan</a>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-bold text-slate-900">{{ $edit ? 'Edit pelanggan' : 'Tambah pelanggan' }}</h1>
                @if ($edit)
                    <span class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-xs font-semibold text-slate-600">{{ $customer->kode }}</span>
                @endif
            </div>
            @unless ($edit)
                <p class="mt-1 text-sm text-slate-500">Kode pelanggan (PLG-0001 dan seterusnya) dibuat otomatis setelah disimpan.</p>
            @endunless
        </div>

        <form method="POST" action="{{ $edit ? route('customers.update', $customer) : route('customers.store') }}"
              class="space-y-5">
            @csrf
            @if ($edit) @method('PUT') @endif

            <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div>
                    <label for="nama" class="{{ $label }}">Nama pelanggan</label>
                    <input id="nama" name="nama" type="text" maxlength="100" required autofocus
                           value="{{ old('nama', $customer?->nama) }}" class="{{ $input }}">
                    @error('nama') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="telepon" class="{{ $label }}">Nomor HP <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                    <input id="telepon" name="telepon" type="text" inputmode="tel" maxlength="30"
                           value="{{ old('telepon', $customer?->telepon) }}" class="{{ $input }}">
                    @error('telepon') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="alamat" class="{{ $label }}">Alamat <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                    <input id="alamat" name="alamat" type="text" maxlength="255"
                           value="{{ old('alamat', $customer?->alamat) }}" class="{{ $input }}">
                    @error('alamat') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="limit_kasbon" class="{{ $label }}">Limit kasbon <span class="font-normal text-slate-400">(kosongkan kalau tanpa batas)</span></label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-sm text-slate-500">Rp</span>
                        <input id="limit_kasbon" name="limit_kasbon" type="number" min="0" step="any" inputmode="decimal"
                               value="{{ old('limit_kasbon', $customer?->limit_kasbon !== null ? (float) $customer->limit_kasbon : '') }}"
                               class="{{ $input }} pl-10">
                    </div>
                    @error('limit_kasbon') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    <p class="mt-1 text-xs text-slate-500">Kasir hanya diberi peringatan kalau utang melewati limit, transaksinya tetap bisa dicatat.</p>
                </div>
            </section>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('customers.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100">Batal</a>
                <button type="submit" class="rounded-xl bg-blue-800 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">
                    {{ $edit ? 'Simpan perubahan' : 'Tambah pelanggan' }}
                </button>
            </div>
        </form>
    </div>
</x-app-layout>