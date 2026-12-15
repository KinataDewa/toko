<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\HeldOrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::redirect('/', '/login');

Route::get('/storage/{path}', function (string $path) {
    $path = ltrim($path, '/');

    if (
        $path === ''
        || str_contains($path, '..')
        || str_contains($path, "\0")
        || preg_match('#(^|/)\.#', $path)
        || ! Storage::disk('public')->exists($path)
    ) {
        abort(404);
    }

    return Storage::disk('public')->response($path, null, [
        'Cache-Control' => 'public, max-age=2592000',
    ]);
})->where('path', '.*')->withoutMiddleware('web')->name('storage.public');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified', EnsureUserIsActive::class])->name('dashboard');

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Pemilik dan kasir
    Route::get('/produk', [ProductController::class, 'index'])->name('products.index');

    Route::get('/kasir', [SaleController::class, 'create'])->name('sales.create');
    Route::post('/kasir', [SaleController::class, 'store'])->name('sales.store');
    Route::get('/struk/{sale}', [SaleController::class, 'receipt'])->name('sales.receipt');
    Route::get('/riwayat', [SaleController::class, 'index'])->name('sales.index');

    Route::get('/pesanan-tersimpan', [HeldOrderController::class, 'index'])->name('held.index');
    Route::post('/pesanan-tersimpan', [HeldOrderController::class, 'store'])->name('held.store');
    Route::delete('/pesanan-tersimpan/{held}', [HeldOrderController::class, 'destroy'])->name('held.destroy');

    // Pelanggan dan kasbon (pemilik dan kasir)
    Route::get('/pelanggan', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/pelanggan/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
    Route::post('/pelanggan/{customer}/bayar', [CustomerController::class, 'pay'])->whereNumber('customer')->name('customers.pay');
    
    // Hanya pemilik & super admin
    Route::middleware('role:owner,super_admin')->group(function () {
         Route::get('/pelanggan/tambah', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/pelanggan', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/pelanggan/{customer}/edit', [CustomerController::class, 'edit'])->whereNumber('customer')->name('customers.edit');
        Route::put('/pelanggan/{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->name('customers.update');
        Route::patch('/pelanggan/{customer}/aktif', [CustomerController::class, 'toggle'])->whereNumber('customer')->name('customers.toggle');
        Route::delete('/pelanggan/{customer}', [CustomerController::class, 'destroy'])->whereNumber('customer')->name('customers.destroy');
        Route::post('/pelanggan/pembayaran/{payment}/batal', [CustomerController::class, 'cancelPayment'])->whereNumber('payment')->name('customers.payment.cancel');
        
        Route::get('/produk/tambah', [ProductController::class, 'create'])->name('products.create');
        Route::post('/produk', [ProductController::class, 'store'])->name('products.store');
        Route::get('/produk/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/produk/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::patch('/produk/{product}/aktif', [ProductController::class, 'toggle'])->name('products.toggle');
        Route::delete('/produk/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

        Route::get('/stok', [StockController::class, 'index'])->name('stock.index');
        Route::post('/stok/masuk', [StockController::class, 'store'])->name('stock.store');
        Route::get('/stok/koreksi', [StockController::class, 'opname'])->name('stock.opname');
        Route::post('/stok/koreksi', [StockController::class, 'adjust'])->name('stock.adjust');

        Route::post('/riwayat/{sale}/batal', [SaleController::class, 'cancel'])->name('sales.cancel');

        Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');

        Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
        Route::get('/pengguna/tambah', [UserController::class, 'create'])->name('users.create');
        Route::post('/pengguna', [UserController::class, 'store'])->name('users.store');
        Route::get('/pengguna/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/pengguna/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/pengguna/{user}/aktif', [UserController::class, 'toggle'])->name('users.toggle');
    });

    // Hanya super admin
    Route::middleware('role:super_admin')->group(function () {
        Route::get('/riwayat/{sale}/edit', [SaleController::class, 'edit'])->name('sales.edit');
        Route::put('/riwayat/{sale}', [SaleController::class, 'update'])->name('sales.update');
        Route::delete('/riwayat/{sale}', [SaleController::class, 'destroy'])->name('sales.destroy');
        Route::delete('/stok/riwayat/{movement}', [StockController::class, 'destroyMovement'])->name('stock.movements.destroy');
    });
});

require __DIR__.'/auth.php';