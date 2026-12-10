<?php

namespace App\Http\Controllers;

use App\Models\HeldOrder;
use Illuminate\Http\Request;

class HeldOrderController extends Controller
{
    /** Daftar pesanan tersimpan (JSON, dibaca halaman kasir). */
    public function index()
    {
        $rows = HeldOrder::with('user:id,name')
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn ($h) => [
                'id' => $h->id,
                'label' => $h->label,
                'oleh' => $h->user?->name,
                'waktu' => $h->created_at->format('d/m H:i'),
                'gro_mode' => (bool) $h->gro_mode,
                'items' => $h->items,
            ])
            ->values();

        return response()->json($rows);
    }

    /** Simpan isi keranjang sebagai pesanan tersimpan. Stok tidak berubah. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'label' => 'nullable|string|max:60',
            'gro_mode' => 'nullable|boolean',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.unit_id' => 'required|integer',
            'items.*.satuan' => 'nullable|string|max:30',
            'items.*.jumlah' => 'required|numeric|gt:0',
            'items.*.grosir' => 'nullable|boolean',
        ]);

        $held = HeldOrder::create([
            'user_id' => $request->user()->id,
            'label' => $data['label'] ?? null,
            'gro_mode' => (bool) ($data['gro_mode'] ?? false),
            'items' => array_values($data['items']),
        ]);

        return response()->json(['id' => $held->id]);
    }

    public function destroy(HeldOrder $held)
    {
        $held->delete();

        return response()->json(['ok' => true]);
    }
}