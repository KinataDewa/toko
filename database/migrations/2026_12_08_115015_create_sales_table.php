<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('metode_bayar', 20)->default('tunai'); // tunai | qris | transfer
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('bayar', 14, 2)->default(0);
            $table->decimal('kembalian', 14, 2)->default(0);
            $table->string('status', 20)->default('selesai');     // selesai | batal
            $table->string('catatan')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('nama');                                // salinan nama saat transaksi
            $table->string('satuan', 20);                          // satuan yang dijual (bungkus/slop/kardus)
            $table->decimal('isi', 12, 3)->default(1);             // isi satuan itu (dalam satuan terkecil)
            $table->decimal('jumlah', 12, 3);                      // jumlah sesuai satuan
            $table->decimal('qty_dasar', 12, 3);                   // jumlah dalam satuan terkecil
            $table->decimal('harga', 12, 2);                       // harga per satuan yang dijual
            $table->decimal('harga_beli', 12, 2)->default(0);      // modal per satuan terkecil (salinan, untuk laba)
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};