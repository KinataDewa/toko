@php
    $input = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-700/15';
    $label = 'block text-sm font-medium text-slate-700';
    $edit = $user !== null;
    $self = $edit && $user->id === auth()->id();
@endphp

<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('users.index') }}" class="text-sm font-medium text-blue-800 hover:underline">← Kembali ke pengguna</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $edit ? 'Edit pengguna' : 'Tambah pengguna' }}</h1>
    </x-slot>

    @if ($errors->any())
        <div class="mx-auto mb-5 max-w-xl rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <div class="font-semibold">Ada isian yang perlu diperbaiki:</div>
            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $edit ? route('users.update', $user) : route('users.store') }}"
          x-data="{ show: false }" class="mx-auto max-w-xl space-y-5">
        @csrf
        @if ($edit)
            @method('PUT')
        @endif

        <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h2 class="text-base font-semibold text-slate-900">Data akun</h2>

            <div>
                <label for="name" class="{{ $label }}">Nama</label>
                <input id="name" name="name" type="text" value="{{ old('name', $user?->name) }}" required class="{{ $input }}">
            </div>

            <div>
                <label for="email" class="{{ $label }}">Email (untuk login)</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user?->email) }}" required
                       autocomplete="off" placeholder="mis. kasir2@toko.test" class="{{ $input }}">
                <p class="mt-1 text-xs text-slate-500">Tidak harus email asli, tapi harus unik. Dipakai untuk login.</p>
            </div>

            <div>
                <label for="role" class="{{ $label }}">Peran</label>
                @if ($self)
                    <input type="hidden" name="role" value="{{ $user->role }}">
                    <div class="mt-1 rounded-xl bg-slate-100 px-3.5 py-2.5 text-sm text-slate-600">{{ $user->roleLabel() }} (tidak bisa diubah untuk akunmu sendiri)</div>
                @else
                    <select id="role" name="role" class="{{ $input }}">
                        <option value="kasir" @selected(old('role', $user?->role ?? 'kasir') === 'kasir')>Kasir (kasir, produk, riwayat)</option>
                        <option value="owner" @selected(old('role', $user?->role) === 'owner')>Pemilik (semua fitur)</option>
                        @if (auth()->user()->isSuperAdmin())
                            <option value="super_admin" @selected(old('role', $user?->role) === 'super_admin')>Super Admin (semua fitur + edit &amp; hapus permanen transaksi)</option>
                        @endif
                    </select>
                @endif
            </div>
        </section>

        <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div>
                <h2 class="text-base font-semibold text-slate-900">{{ $edit ? 'Ganti password' : 'Password' }}</h2>
                @if ($edit)
                    <p class="text-sm text-slate-500">Kosongkan kalau tidak ingin mengganti password.</p>
                @endif
            </div>

            <div>
                <label for="password" class="{{ $label }}">{{ $edit ? 'Password baru' : 'Password' }}</label>
                <div class="relative">
                    <input id="password" name="password" :type="show ? 'text' : 'password'" autocomplete="new-password"
                           {{ $edit ? '' : 'required' }} placeholder="minimal 8 karakter" class="{{ $input }} pr-20">
                    <button type="button" @click="show = !show"
                            class="absolute inset-y-0 right-0 mt-1 px-3 text-sm font-medium text-blue-800 hover:underline" x-text="show ? 'Sembunyi' : 'Lihat'"></button>
                </div>
            </div>

            <div>
                <label for="password_confirmation" class="{{ $label }}">Ulangi password</label>
                <input id="password_confirmation" name="password_confirmation" :type="show ? 'text' : 'password'"
                       autocomplete="new-password" {{ $edit ? '' : 'required' }} class="{{ $input }}">
            </div>
        </section>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('users.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100">Batal</a>
            <button type="submit" class="rounded-xl bg-blue-800 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">
                {{ $edit ? 'Simpan perubahan' : 'Tambah pengguna' }}
            </button>
        </div>
    </form>
</x-app-layout>