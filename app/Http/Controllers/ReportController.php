<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'dari' => 'nullable|date',
            'sampai' => 'nullable|date',
            'urut' => 'nullable|in:omzet,qty',
        ]);

        $dari = $request->input('dari') ?: today()->startOfMonth()->toDateString();
        $sampai = $request->input('sampai') ?: today()->toDateString();
        if ($dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $urut = $request->input('urut', 'omzet');

        // transaksi selesai pada periode (tanpa yang batal)
        $sales = fn () => Sale::query()
            ->where('status', 'selesai')
            ->whereDate('created_at', '>=', $dari)
            ->whereDate('created_at', '<=', $sampai);

        // item penjualan pada periode
        $items = fn () => DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'selesai')
            ->whereDate('sales.created_at', '>=', $dari)
            ->whereDate('sales.created_at', '<=', $sampai);

        // laba = penjualan - modal real (harga beli lot yang benar-benar terjual)
        $labaExpr = 'SUM(sale_items.subtotal - sale_items.modal)';

        $omzet = (float) $sales()->sum('total');
        $jumlah = $sales()->count();
        $batal = Sale::where('status', 'batal')
            ->whereDate('created_at', '>=', $dari)
            ->whereDate('created_at', '<=', $sampai)
            ->count();

        $ringkas = $items()
            ->selectRaw("COALESCE($labaExpr, 0) as laba, COALESCE(SUM(CASE WHEN sale_items.modal <= 0 THEN 1 ELSE 0 END), 0) as tanpa_modal")
            ->first();
        $laba = (float) $ringkas->laba;
        $tanpaModal = (int) $ringkas->tanpa_modal;

        $perMetode = $sales()
            ->selectRaw('metode_bayar, SUM(total) as total, COUNT(*) as jumlah')
            ->groupBy('metode_bayar')
            ->get()
            ->keyBy('metode_bayar');

        // ---- kasbon ----
        // piutang yang masih beredar saat ini (semua pelanggan)
        $piutangBeredar = (float) Sale::where('status', 'selesai')->sum('piutang');
        // kasbon baru pada periode = total transaksi kasbon dikurangi uang muka
        $kasbonBaru = (float) $sales()
            ->where('metode_bayar', 'kasbon')
            ->selectRaw('COALESCE(SUM(total - bayar), 0) as v')
            ->value('v');
        // cicilan kasbon yang diterima pada periode
        $cicilanDiterima = (float) DB::table('debt_payments')
            ->where('status', 'selesai')
            ->whereDate('created_at', '>=', $dari)
            ->whereDate('created_at', '<=', $sampai)
            ->sum('jumlah');
        // uang yang benar-benar masuk: penjualan lunas + uang muka kasbon + cicilan
        $uangMasuk = (float) $sales()
            ->selectRaw("COALESCE(SUM(CASE WHEN metode_bayar = 'kasbon' THEN bayar ELSE total END), 0) as v")
            ->value('v') + $cicilanDiterima;

        $perKategori = $items()
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->selectRaw("products.kategori as kategori, SUM(sale_items.subtotal) as omzet, $labaExpr as laba")
            ->groupBy('products.kategori')
            ->get()
            ->keyBy('kategori');

        // per hari
        $omzetHarian = $sales()
            ->selectRaw('DATE(created_at) as tgl, COUNT(*) as jumlah, SUM(total) as omzet')
            ->groupBy('tgl')
            ->get()
            ->keyBy('tgl');

        $labaHarian = $items()
            ->selectRaw("DATE(sales.created_at) as tgl, $labaExpr as laba")
            ->groupBy('tgl')
            ->get()
            ->keyBy('tgl');

        $harian = collect($omzetHarian->keys())
            ->merge($labaHarian->keys())
            ->unique()
            ->sortDesc()
            ->values()
            ->map(fn ($tgl) => [
                'tgl' => $tgl,
                'jumlah' => (int) ($omzetHarian[$tgl]->jumlah ?? 0),
                'omzet' => (float) ($omzetHarian[$tgl]->omzet ?? 0),
                'laba' => (float) ($labaHarian[$tgl]->laba ?? 0),
            ]);
        $maxOmzet = max(1, (float) ($harian->max('omzet') ?? 0));

        // barang terlaris
        $terlaris = $items()
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->selectRaw("sale_items.product_id, products.nama, products.satuan_dasar, SUM(sale_items.qty_dasar) as qty, SUM(sale_items.subtotal) as omzet, $labaExpr as laba")
            ->groupBy('sale_items.product_id', 'products.nama', 'products.satuan_dasar')
            ->orderByDesc($urut)
            ->limit(10)
            ->get();

        $menipis = Product::where('aktif', true)
            ->whereColumn('stok', '<=', 'stok_minimum')
            ->orderBy('stok')
            ->limit(10)
            ->get(['id', 'nama', 'stok', 'stok_minimum', 'satuan_dasar']);

        // nilai stok yang masih ada, dengan modal aslinya per lot
        $nilaiStok = (float) DB::table('stock_lots')
            ->where('qty_sisa', '>', 0)
            ->selectRaw('COALESCE(SUM(qty_sisa * harga_beli), 0) as nilai')
            ->value('nilai');

        return view('reports.index', compact(
            'dari', 'sampai', 'urut', 'omzet', 'jumlah', 'batal', 'laba', 'tanpaModal',
            'perMetode', 'perKategori', 'harian', 'maxOmzet', 'terlaris', 'menipis', 'nilaiStok',
            'piutangBeredar', 'kasbonBaru', 'cicilanDiterima', 'uangMasuk'
        ));
    }
}