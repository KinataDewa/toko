<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Toko') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
</head>
<body class="font-sans antialiased bg-slate-100 text-slate-800">
@php
    $user = auth()->user();
    $isOwner = $user->role === 'owner';
    $menu = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'match' => ['dashboard'], 'roles' => ['owner', 'kasir'],
         'icon' => 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10'],
        ['label' => 'Kasir', 'route' => 'sales.create', 'match' => ['sales.create', 'sales.store', 'sales.receipt'], 'roles' => ['owner', 'kasir'],
         'icon' => 'M3 3h18v4H3zM5 7v14h14V7M9 11h6'],
        ['label' => 'Produk', 'route' => 'products.index', 'match' => ['products.*'], 'roles' => ['owner', 'kasir'],
         'icon' => 'M20 7l-8-4-8 4v10l8 4 8-4zM4 7l8 4 8-4M12 11v10'],
        ['label' => 'Stok Masuk', 'route' => 'stock.index', 'match' => ['stock.index', 'stock.store'], 'roles' => ['owner'],
         'icon' => 'M12 5v14M5 12h14'],
        ['label' => 'Koreksi Stok', 'route' => 'stock.opname', 'match' => ['stock.opname', 'stock.adjust'], 'roles' => ['owner'],
         'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2M9 14l2 2 4-4'],
        ['label' => 'Riwayat', 'route' => 'sales.index', 'match' => ['sales.index', 'sales.cancel'], 'roles' => ['owner', 'kasir'],
         'icon' => 'M12 8v4l3 2M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['label' => 'Laporan', 'route' => 'reports.index', 'match' => ['reports.*'], 'roles' => ['owner'],
         'icon' => 'M4 20V10M10 20V4M16 20v-8M22 20H2'],
        ['label' => 'Pengguna', 'route' => 'users.index', 'match' => ['users.*'], 'roles' => ['owner'],
         'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
    ];
@endphp

<div x-data="{ open: false }" class="min-h-screen">
    {{-- Latar gelap saat menu HP terbuka --}}
    <div x-cloak x-show="open" x-transition.opacity @click="open = false"
         class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden"></div>

    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:translate-x-0"
           :class="open ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-slate-100 px-5">
            <div class="grid h-9 w-9 place-items-center rounded-xl bg-emerald-600 text-lg font-bold text-white shadow-sm">T</div>
            <span class="truncate font-semibold text-slate-900">{{ config('app.name', 'Toko') }}</span>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto p-3">
            @foreach ($menu as $item)
                @continue(! in_array($user->role, $item['roles'], true))

                @if (! empty($item['soon']))
                    <div class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-slate-400">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/></svg>
                        <span>{{ $item['label'] }}</span>
                        <span class="ml-auto rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-slate-400">Segera</span>
                    </div>
                @else
                    @php $active = request()->routeIs(...$item['match']); @endphp
                    <a href="{{ route($item['route']) }}"
                       class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition
                              {{ $active ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/></svg>
                        {{ $item['label'] }}
                    </a>
                @endif
            @endforeach
        </nav>

        <div class="border-t border-slate-100 p-4 text-xs text-slate-400">
            Masuk sebagai {{ $isOwner ? 'Pemilik' : 'Kasir' }}
        </div>
    </aside>

    {{-- Konten --}}
    <div class="lg:pl-64">
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/80 px-4 backdrop-blur sm:px-6 lg:px-8">
            <button type="button" @click="open = true"
                    class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" aria-label="Buka menu">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>

            <div class="ml-auto" x-data="{ o: false }" @keydown.escape.window="o = false">
                <div class="relative">
                    <button type="button" @click="o = !o"
                            class="flex items-center gap-3 rounded-xl py-1.5 pl-2 pr-3 hover:bg-slate-100">
                        <span class="grid h-9 w-9 place-items-center rounded-full bg-emerald-100 text-sm font-semibold text-emerald-700">
                            {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                        </span>
                        <span class="hidden text-left sm:block">
                            <span class="block text-sm font-medium leading-tight text-slate-900">{{ $user->name }}</span>
                            <span class="block text-xs text-slate-500">{{ $isOwner ? 'Pemilik' : 'Kasir' }}</span>
                        </span>
                        <svg class="hidden h-4 w-4 text-slate-400 sm:block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                    </button>

                    <div x-cloak x-show="o" @click.outside="o = false" x-transition
                         class="absolute right-0 mt-2 w-52 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                        <div class="border-b border-slate-100 px-4 py-2 text-xs text-slate-500 sm:hidden">{{ $user->name }}</div>
                        <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">Profil &amp; password</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50">Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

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
</body>
</html>