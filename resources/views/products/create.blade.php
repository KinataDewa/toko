<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:text-slate-800">← Kembali ke produk</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Tambah produk</h1>
    </x-slot>

    @include('products._form', [
        'action' => route('products.store'),
        'httpMethod' => 'POST',
        'product' => null,
        'submit' => 'Simpan produk',
    ])
</x-app-layout>