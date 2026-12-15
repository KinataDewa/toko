@php
    $roleLabel = ['super_admin' => 'Super Admin', 'owner' => 'Pemilik', 'kasir' => 'Kasir'];
    $viewerIsSuperAdmin = auth()->user()->isSuperAdmin();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Pengguna</h1>
                <p class="text-sm text-slate-500">
                    {{ $viewerIsSuperAdmin ? 'Kelola akun super admin, pemilik, dan kasir.' : 'Kelola akun pemilik dan kasir.' }}
                </p>
            </div>
            <a href="{{ route('users.create') }}"
               class="inline-flex items-center gap-2 rounded-xl bg-blue-800 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-900">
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

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($users as $u)
            @php
                $self = $u->id === auth()->id();
                $canManage = ! $u->isSuperAdmin() || $viewerIsSuperAdmin;
                $badgeClass = match ($u->role) {
                    'super_admin' => 'bg-purple-700 text-white',
                    'owner' => 'bg-blue-800 text-white',
                    default => 'bg-slate-100 text-slate-700',
                };
            @endphp
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm {{ $u->is_active ? '' : 'bg-slate-50' }}">
                <div class="flex items-start gap-3">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full text-base font-semibold {{ $u->is_active ? 'bg-blue-100 text-blue-800' : 'bg-slate-200 text-slate-500' }}">
                        {{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2">
                            <span class="truncate text-base font-semibold {{ $u->is_active ? 'text-slate-900' : 'text-slate-500' }}">{{ $u->name }}</span>
                            @if ($self)<span class="text-xs text-slate-500">(kamu)</span>@endif
                        </div>
                        <div class="truncate text-sm text-slate-500">{{ $u->email }}</div>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span class="rounded-md px-2 py-0.5 text-xs font-semibold {{ $badgeClass }}">
                                {{ $roleLabel[$u->role] ?? $u->role }}
                            </span>
                            @if ($u->is_active)
                                <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Aktif</span>
                            @else
                                <span class="rounded-md bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-600">Nonaktif</span>
                            @endif
                        </div>
                    </div>
                </div>

                @if ($canManage)
                    <div class="mt-3 flex items-center justify-end gap-1 border-t border-slate-100 pt-3">
                        <a href="{{ route('users.edit', $u) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium text-blue-800 hover:bg-blue-50">Edit</a>
                        @unless ($self)
                            <form method="POST" action="{{ route('users.toggle', $u) }}"
                                  onsubmit="return confirm('{{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan kembali' }} akun {{ $u->name }}?')">
                                @csrf
                                @method('PATCH')
                                <button type="submit"
                                        class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $u->is_active ? 'text-red-600 hover:bg-red-50' : 'text-emerald-700 hover:bg-emerald-50' }}">
                                    {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
                        @endunless
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</x-app-layout>