@php
    $roleLabel = ['owner' => 'Pemilik', 'kasir' => 'Kasir'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Pengguna</h1>
                <p class="text-sm text-slate-500">Kelola akun pemilik dan kasir.</p>
            </div>
            <a href="{{ route('users.create') }}"
               class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                Tambah pengguna
            </a>
        </div>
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

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Nama</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Peran</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($users as $u)
                    @php $self = $u->id === auth()->id(); @endphp
                    <tr class="{{ $u->is_active ? '' : 'bg-slate-50 text-slate-400' }}">
                        <td class="whitespace-nowrap px-4 py-3 font-medium {{ $u->is_active ? 'text-slate-900' : '' }}">
                            {{ $u->name }}
                            @if ($self)<span class="ml-1 text-xs font-normal text-slate-400">(kamu)</span>@endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $u->email }}</td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <span class="rounded-md px-2 py-0.5 text-xs font-semibold {{ $u->role === 'owner' ? 'bg-amber-100 text-amber-700' : 'bg-sky-100 text-sky-700' }}">
                                {{ $roleLabel[$u->role] ?? $u->role }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">
                            @if ($u->is_active)
                                <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Aktif</span>
                            @else
                                <span class="rounded-md bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-600">Nonaktif</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('users.edit', $u) }}" class="rounded-lg px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100">Edit</a>
                            @unless ($self)
                                <form method="POST" action="{{ route('users.toggle', $u) }}" class="inline"
                                      onsubmit="return confirm('{{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan kembali' }} akun {{ $u->name }}?')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                            class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $u->is_active ? 'text-red-600 hover:bg-red-50' : 'text-emerald-600 hover:bg-emerald-50' }}">
                                        {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-app-layout>