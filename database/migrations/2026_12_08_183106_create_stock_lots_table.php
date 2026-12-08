<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('stock_movement_id')->nullable();
            $table->decimal('harga_beli', 16, 6)->default(0); // per satuan terkecil
            $table->decimal('qty_awal', 14, 3);
            $table->decimal('qty_sisa', 14, 3);
            $table->timestamps();

            $table->index(['product_id', 'qty_sisa', 'id']);
        });

        Schema::create('sale_item_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_lot_id')->nullable()->constrained('stock_lots')->nullOnDelete();
            $table->decimal('qty', 14, 3);
            $table->decimal('harga_beli', 16, 6)->default(0);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('modal', 16, 4)->default(0)->after('harga_beli'); // total modal baris ini
        });

        // stok yang sudah ada -> lot awal dengan harga beli produk saat ini
        $now = now();
        foreach (DB::table('products')->where('stok', '>', 0)->get(['id', 'stok', 'harga_beli']) as $p) {
            DB::table('stock_lots')->insert([
                'product_id' => $p->id,
                'harga_beli' => $p->harga_beli,
                'qty_awal' => $p->stok,
                'qty_sisa' => $p->stok,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // penjualan lama: modal = harga beli tersimpan x jumlah
        DB::statement('UPDATE sale_items SET modal = harga_beli * qty_dasar');
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('modal');
        });
        Schema::dropIfExists('sale_item_lots');
        Schema::dropIfExists('stock_lots');
    }
};