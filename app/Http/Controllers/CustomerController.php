<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $filter = $request->query('filter') === 'utang' ? 'utang' : 'semua';

        $berutang = fn ($s) => $s->where('status', 'selesai')->where('piutang', '>', 0);

        $customers = Customer::query()
            ->withSum(['sales as utang' => fn ($s) => $s->where('status', 'selesai')], 'piutang')
            ->withCount(['sales', 'payments'])
            ->when($q !== '', function ($w) use ($q) {
                $w->where(function ($x) use ($q) {
                    $x->where('nama', 'like', "%{$q}%")
                        ->orWhere('telepon', 'like', "%{$q}%")
                        ->orWhere('kode', 'like', "%{$q}%");
                });
            })
            ->when($filter === 'utang', fn ($w) => $w->whereHas('sales', $berutang))
            ->orderBy('nama')
            ->paginate(20)
            ->withQueryString();

        return view('customers.index', [
            'customers' => $customers,
            'q' => $q,
            'filter' => $filter,
            'totalPiutang' => (float) Sale::where('status', 'selesai')->sum('piutang'),
            'jumlahBerutang' => Customer::whereHas('sales', $berutang)->count(),
            'jumlahSemua' => Customer::count(),
        ]);
    }

    public function create()
    {
        return view('customers.form', ['customer' => null]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $customer = Customer::create($data + ['aktif' => true]);

        return redirect()->route('customers.index')
            ->with('status', "Pelanggan {$customer->kode} ({$customer->nama}) disimpan.")
            ->with('peringatan', $this->peringatanKembar($customer));
    }

    public function edit(Customer $customer)
    {
        return view('customers.form', ['customer' => $customer]);
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($this->validated($request));

        return redirect()->route('customers.index')
            ->with('status', "Pelanggan {$customer->kode} ({$customer->nama}) diperbarui.")
            ->with('peringatan', $this->peringatanKembar($customer));
    }

    public function show(Customer $customer)
    {
        return view('customers.show', [
            'customer' => $customer,
            'utang' => $customer->sisa_utang,
            'sales' => $customer->sales()->where('metode_bayar', 'kasbon')->latest('id')->limit(50)->get(),
            'payments' => $customer->payments()->with('user')->latest('id')->limit(50)->get(),
        ]);
    }

    public function destroy(Customer $customer)
    {
        if ($customer->sales()->exists() || $customer->payments()->exists()) {
            return back()->with('error', 'Pelanggan ini sudah punya riwayat kasbon, jadi tidak bisa dihapus. Nonaktifkan saja.');
        }

        $label = "{$customer->kode} ({$customer->nama})";
        $customer->delete();

        return redirect()->route('customers.index')->with('status', "Pelanggan {$label} dihapus.");
    }

    public function toggle(Customer $customer)
    {
        if ($customer->aktif && $customer->sisa_utang > 0) {
            return back()->with('error', 'Pelanggan ini masih punya utang, jadi belum bisa dinonaktifkan.');
        }

        $customer->update(['aktif' => ! $customer->aktif]);

        return back()->with('status', $customer->aktif ? 'Pelanggan diaktifkan kembali.' : 'Pelanggan dinonaktifkan.');
    }

    public function pay(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'jumlah' => ['required', 'numeric', 'gt:0'],
            'metode' => ['required', 'in:tunai,qris,transfer'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($customer, $data, $request) {
            $sales = Sale::where('customer_id', $customer->id)
                ->where('status', 'selesai')
                ->where('piutang', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $utang = round((float) $sales->sum('piutang'), 2);
            $jumlah = round((float) $data['jumlah'], 2);

            if ($utang <= 0) {
                throw ValidationException::withMessages(['jumlah' => 'Pelanggan ini tidak punya utang.']);
            }
            if ($jumlah > $utang + 0.001) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah melebihi sisa utang (Rp' . number_format($utang, 0, ',', '.') . ').',
                ]);
            }

            $payment = DebtPayment::create([
                'customer_id' => $customer->id,
                'user_id' => $request->user()->id,
                'jumlah' => $jumlah,
                'metode' => $data['metode'],
                'status' => 'selesai',
                'catatan' => $data['catatan'] ?? null,
            ]);

            // lunasi transaksi paling lama dulu
            $sisa = $jumlah;
            foreach ($sales as $s) {
                if ($sisa <= 0) {
                    break;
                }
                $alokasi = round(min($sisa, (float) $s->piutang), 2);

                DB::table('debt_payment_sales')->insert([
                    'debt_payment_id' => $payment->id,
                    'sale_id' => $s->id,
                    'jumlah' => $alokasi,
                ]);
                Sale::whereKey($s->id)->decrement('piutang', $alokasi);

                $sisa = round($sisa - $alokasi, 2);
            }
        });

        return redirect()->route('customers.show', $customer)->with('status', 'Pembayaran diterima dan utang diperbarui.');
    }

    public function cancelPayment(DebtPayment $payment)
    {
        DB::transaction(function () use ($payment) {
            $p = DebtPayment::lockForUpdate()->findOrFail($payment->id);
            if ($p->status !== 'selesai') {
                return;
            }

            $rows = DB::table('debt_payment_sales')->where('debt_payment_id', $p->id)->get();
            foreach ($rows as $r) {
                Sale::whereKey($r->sale_id)->increment('piutang', $r->jumlah);
            }
            $p->update(['status' => 'batal']);
        });

        return redirect()->route('customers.show', $payment->customer_id)
            ->with('status', 'Pembayaran dibatalkan dan utang dikembalikan.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'limit_kasbon' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], [
            'nama.required' => 'Nama pelanggan wajib diisi.',
            'limit_kasbon.numeric' => 'Limit harus berupa angka.',
        ]);
    }

    // peringatan (bukan blokir) kalau nomor HP sama dengan pelanggan lain
    private function peringatanKembar(Customer $customer): ?string
    {
        if (! $customer->telepon) {
            return null;
        }

        $lain = Customer::where('telepon', $customer->telepon)->where('id', '!=', $customer->id)->first();

        return $lain ? "Nomor {$customer->telepon} juga dipakai {$lain->kode} ({$lain->nama}). Pastikan ini bukan orang yang sama." : null;
    }
}