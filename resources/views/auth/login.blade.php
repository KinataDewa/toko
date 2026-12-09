<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk · {{ config('toko.nama', config('app.name')) }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-slate-50 font-sans text-slate-900 antialiased">
    @php
        $nama = config('toko.nama', config('app.name'));
        $input = 'block w-full rounded-xl border bg-white px-3.5 py-3 text-base shadow-sm placeholder:text-slate-400 focus:outline-none focus:ring-4';
    @endphp

    <main class="flex min-h-full flex-col items-center justify-center px-4 py-10">
        <div class="w-full max-w-md">
            {{-- Merek --}}
            <div class="mb-8 flex flex-col items-center text-center">
                <span class="grid h-16 w-16 place-items-center rounded-2xl bg-blue-800 text-3xl font-bold text-white shadow-lg shadow-blue-900/20">
                    {{ mb_strtoupper(mb_substr($nama, 0, 1)) }}
                </span>
                <h1 class="mt-4 text-2xl font-bold tracking-tight text-slate-900">{{ $nama }}</h1>
                <p class="mt-1 text-sm text-slate-500">Masuk untuk membuka kasir dan stok</p>
            </div>

            {{-- Kartu --}}
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                @if (session('status'))
                    <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 flex gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v5M12 16.5v.01"/></svg>
                        <div>{{ $errors->first() }}</div>
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" x-data="{ show: false }" class="space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                               placeholder="nama@toko.test"
                               class="{{ $input }} {{ $errors->has('email') ? 'border-red-400 focus:border-red-500 focus:ring-red-500/15' : 'border-slate-300 focus:border-blue-700 focus:ring-blue-700/15' }}">
                    </div>

                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">Password</label>
                        <div class="relative">
                            <input id="password" name="password" :type="show ? 'text' : 'password'" required autocomplete="current-password"
                                   placeholder="Masukkan password"
                                   class="{{ $input }} pr-20 border-slate-300 focus:border-blue-700 focus:ring-blue-700/15">
                            <button type="button" @click="show = !show"
                                    class="absolute inset-y-0 right-0 px-4 text-sm font-medium text-blue-800 hover:underline"
                                    x-text="show ? 'Sembunyi' : 'Lihat'"></button>
                        </div>
                    </div>

                    <label class="flex items-center gap-2.5 text-sm text-slate-600">
                        <input type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-blue-800 focus:ring-blue-700">
                        Ingat saya di perangkat ini
                    </label>

                    <button type="submit"
                            class="w-full rounded-xl bg-blue-800 px-4 py-3.5 text-base font-semibold text-white shadow-sm shadow-blue-900/20 transition hover:bg-blue-900 active:bg-blue-950">
                        Masuk
                    </button>
                </form>
            </div>

            <p class="mt-6 text-center text-xs text-slate-400">
                Lupa password? Hubungi pemilik toko untuk meresetnya.
            </p>
        </div>
    </main>
</body>
</html>