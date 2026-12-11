@php
    $rp = fn ($n) => number_format((float) $n, 0, ',', '.');
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', ''), '0'), ',');
    $metode = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer', 'kasbon' => 'Kasbon'][$sale->metode_bayar] ?? $sale->metode_bayar;
    $kasbon = $sale->metode_bayar === 'kasbon';
    $sisaAwal = max(0, (float) $sale->total - (float) $sale->bayar);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $sale->invoice }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: #000; font-family: ui-monospace, Menlo, Consolas, "Courier New", monospace; }
        .bar { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; padding: 16px; font-family: system-ui, sans-serif; }
        .btn { border: 0; border-radius: 10px; padding: 10px 16px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-main { background: #059669; color: #fff; }
        .btn-alt { background: #fff; color: #334155; box-shadow: inset 0 0 0 1px #cbd5e1; }
        .notice { width: 100%; text-align: center; font-size: 14px; color: #065f46; }
        .struk { width: 58mm; margin: 0 auto 24px; background: #fff; padding: 4mm 3mm; font-size: 11px; line-height: 1.4; }
        .c { text-align: center; }
        .b { font-weight: 700; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .hr { border-top: 1px dashed #000; margin: 6px 0; }
        .big { font-size: 13px; }
        .batal { text-align: center; font-weight: 700; border: 1px solid #000; margin: 4px 0; padding: 2px; }
        @media screen { .struk { zoom: 1.4; } }
        @page { size: 58mm auto; margin: 0; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .struk { margin: 0; width: 58mm; padding: 2mm 3mm; zoom: 1; }
        }
    </style>
</head>
<body>
    <div class="bar no-print">
        @if (session('status'))
            <div class="notice">✓ {{ session('status') }}</div>
        @endif
        <button type="button" class="btn btn-main" onclick="window.print()">Cetak struk</button>
        <a href="{{ route('sales.create') }}" class="btn btn-alt">Transaksi baru</a>
        <a href="{{ route('dashboard') }}" class="btn btn-alt">Dashboard</a>
    </div>

    <div class="struk">
        <div class="c b big">{{ config('toko.nama') }}</div>
        @if (config('toko.alamat'))<div class="c">{{ config('toko.alamat') }}</div>@endif
        @if (config('toko.telp'))<div class="c">Telp {{ config('toko.telp') }}</div>@endif

        <div class="hr"></div>
        <div class="row"><span>No</span><span>{{ $sale->invoice }}</span></div>
        <div class="row"><span>Tanggal</span><span>{{ $sale->created_at->format('d/m/Y H:i') }}</span></div>
        <div class="row"><span>Kasir</span><span>{{ $sale->user?->name ?? '-' }}</span></div>
        @if ($kasbon && $sale->customer)
            <div class="row"><span>Pelanggan</span><span>{{ $sale->customer->nama }}</span></div>
        @endif
        @if ($sale->status === 'batal')
            <div class="batal">DIBATALKAN</div>
        @endif
        <div class="hr"></div>

        @foreach ($sale->items as $it)
            <div>{{ $it->nama }}</div>
            <div class="row">
                <span>{{ $fmt($it->jumlah) }} {{ $it->satuan }} x {{ $rp($it->harga) }}</span>
                <span>{{ $rp($it->subtotal) }}</span>
            </div>
        @endforeach

        <div class="hr"></div>
        <div class="row b big"><span>TOTAL</span><span>{{ $rp($sale->total) }}</span></div>
        @if ($kasbon)
            <div class="row"><span>Uang muka</span><span>{{ $rp($sale->bayar) }}</span></div>
            <div class="row b"><span>SISA UTANG</span><span>{{ $rp($sisaAwal) }}</span></div>
            @if ($sale->customer)
                <div class="row"><span>Total utang Anda</span><span>{{ $rp($sale->customer->sisa_utang) }}</span></div>
            @endif
            <div class="c b">*** KASBON ***</div>
        @else
            <div class="row"><span>Bayar ({{ $metode }})</span><span>{{ $rp($sale->bayar) }}</span></div>
            @if ($sale->metode_bayar === 'tunai')
                <div class="row"><span>Kembali</span><span>{{ $rp($sale->kembalian) }}</span></div>
            @endif
        @endif
        <div class="hr"></div>

        <div class="c">{{ config('toko.footer') }}</div>
    </div>
</body>
</html>