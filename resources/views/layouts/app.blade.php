<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#1e40af">

    {{-- Tampil seperti aplikasi saat ditambahkan ke layar utama --}}
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="{{ config('toko.nama', config('app.name', 'Toko')) }}">

    <title>{{ config('toko.nama', config('app.name', 'Toko')) }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
</head>
@php
    $user = auth()->user();
    $isOwner = $user->isOwnerOrAbove();
    $roleLabel = $user->roleLabel();
    $namaToko = config('toko.nama', config('app.name', 'Toko'));
    $hariNama = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    $groups = [
        'Utama' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'match' => ['dashboard'], 'roles' => ['super_admin', 'owner', 'kasir'],
             'icon' => 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10'],
            ['label' => 'Kasir', 'route' => 'sales.create', 'match' => ['sales.create', 'sales.store', 'sales.receipt'], 'roles' => ['super_admin', 'owner', 'kasir'],
             'icon' => 'M3 3h18v4H3zM5 7v14h14V7M9 11h6'],
            ['label' => 'Produk', 'route' => 'products.index', 'match' => ['products.*'], 'roles' => ['super_admin', 'owner', 'kasir'],
             'icon' => 'M20 7l-8-4-8 4v10l8 4 8-4zM4 7l8 4 8-4M12 11v10'],
            ['label' => 'Riwayat', 'route' => 'sales.index', 'match' => ['sales.index', 'sales.cancel', 'sales.edit', 'sales.update', 'sales.destroy'], 'roles' => ['super_admin', 'owner', 'kasir'],
             'icon' => 'M12 8v4l3 2M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['label' => 'Pelanggan', 'route' => 'customers.index', 'match' => ['customers.*'], 'roles' => ['super_admin', 'owner', 'kasir'],
             'icon' => 'M17 20h5v-2a3 3 0 00-5.36-1.86M17 20H7m10 0v-2c0-.66-.13-1.28-.36-1.86M7 20H2v-2a3 3 0 015.36-1.86M7 20v-2c0-.66.13-1.28.36-1.86m0 0a5 5 0 019.28 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
        ],
        'Kelola' => [
            ['label' => 'Stok Masuk', 'route' => 'stock.index', 'match' => ['stock.index', 'stock.store'], 'roles' => ['super_admin', 'owner'],
             'icon' => 'M12 5v14M5 12h14'],
            ['label' => 'Koreksi Stok', 'route' => 'stock.opname', 'match' => ['stock.opname', 'stock.adjust'], 'roles' => ['super_admin', 'owner'],
             'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2M9 14l2 2 4-4'],
            ['label' => 'Laporan', 'route' => 'reports.index', 'match' => ['reports.*'], 'roles' => ['super_admin', 'owner'],
             'icon' => 'M4 20V10M10 20V4M16 20v-8M22 20H2'],
            ['label' => 'Pengguna', 'route' => 'users.index', 'match' => ['users.*'], 'roles' => ['super_admin', 'owner'],
             'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
        ],
    ];
@endphp
<body class="font-sans antialiased bg-slate-50 text-slate-800">
<div x-data="{ open: false }" class="min-h-screen">
    {{-- Latar gelap saat menu HP terbuka --}}
    <div x-cloak x-show="open" x-transition.opacity @click="open = false"
         class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-sm lg:hidden"></div>

    {{-- Menu kiri --}}
    <aside class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:w-64 lg:translate-x-0"
           :class="open ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-slate-100 px-5">
            <div class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-blue-700 to-blue-900 text-lg font-bold text-white shadow-sm shadow-blue-900/25">
                {{ mb_strtoupper(mb_substr($namaToko, 0, 1)) }}
            </div>
            <div class="min-w-0">
                <div class="truncate font-semibold leading-tight text-slate-900">{{ $namaToko }}</div>
                <div class="text-xs text-slate-400">Kasir &amp; stok</div>
            </div>
            <button type="button" @click="open = false" class="ml-auto rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 lg:hidden" aria-label="Tutup menu">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        <nav class="flex-1 space-y-5 overflow-y-auto p-3">
            @foreach ($groups as $judul => $items)
                @php $visible = array_filter($items, fn ($it) => in_array($user->role, $it['roles'], true)); @endphp
                @continue(empty($visible))

                <div>
                    <div class="mb-1 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ $judul }}</div>
                    <div class="space-y-0.5">
                        @foreach ($visible as $item)
                            @php $active = request()->routeIs(...$item['match']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                                      {{ $active ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                                <svg class="h-5 w-5 shrink-0 {{ $active ? 'text-blue-800' : 'text-slate-400 group-hover:text-slate-600' }}" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/></svg>
                                {{ $item['label'] }}
                                @if ($active)
                                    <span class="ml-auto h-1.5 w-1.5 rounded-full bg-blue-800"></span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        <div class="border-t border-slate-100 p-3">
            <div class="flex items-center gap-3 rounded-xl bg-slate-50 px-3 py-2.5">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-blue-100 text-xs font-semibold text-blue-800">
                    {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                </span>
                <div class="min-w-0 text-xs">
                    <div class="truncate font-medium text-slate-800">{{ $user->name }}</div>
                    <div class="text-slate-400">Masuk sebagai {{ $roleLabel }}</div>
                </div>
            </div>
        </div>
    </aside>

    {{-- Konten --}}
    <div class="lg:pl-64">
        <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6 lg:px-8">
            <button type="button" @click="open = true"
                    class="-ml-1 rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" aria-label="Buka menu">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="truncate text-sm font-semibold text-slate-900 lg:hidden">{{ $namaToko }}</div>
            <div class="hidden text-sm text-slate-500 lg:block">
                {{ $hariNama[now()->dayOfWeek] }}, {{ now()->format('d/m/Y') }}
            </div>

            <div class="ml-auto" x-data="{ o: false }" @keydown.escape.window="o = false">
                <div class="relative">
                    <button type="button" @click="o = !o"
                            class="flex items-center gap-3 rounded-xl py-1.5 pl-2 pr-3 hover:bg-slate-100">
                        <span class="grid h-9 w-9 place-items-center rounded-full bg-blue-100 text-sm font-semibold text-blue-800">
                            {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                        </span>
                        <span class="hidden text-left sm:block">
                            <span class="block text-sm font-medium leading-tight text-slate-900">{{ $user->name }}</span>
                            <span class="block text-xs text-slate-500">{{ $roleLabel }}</span>
                        </span>
                        <svg class="hidden h-4 w-4 text-slate-400 sm:block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                    </button>

                    <div x-cloak x-show="o" @click.outside="o = false" x-transition
                         class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                        <div class="border-b border-slate-100 px-4 py-2.5">
                            <div class="truncate text-sm font-medium text-slate-900">{{ $user->name }}</div>
                            <div class="truncate text-xs text-slate-500">{{ $user->email }}</div>
                        </div>
                        <a href="{{ route('profile.edit') }}" class="block px-4 py-2.5 text-sm text-slate-700 hover:bg-slate-50">Profil &amp; password</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2.5 text-left text-sm text-red-600 hover:bg-red-50">Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <div class="mx-auto max-w-[1400px]">
            @isset($header)
                <div class="px-4 pt-6 sm:px-6 lg:px-8">
                    {{ $header }}
                </div>
            @endisset

            <main class="p-4 sm:p-6 lg:p-8">
                {{ $slot }}
            </main>
        </div>
    </div>
</div>
</body>
</html>