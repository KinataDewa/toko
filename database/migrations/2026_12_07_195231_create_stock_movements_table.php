<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tipe', 20);                       // masuk | keluar | koreksi
            $table->decimal('jumlah', 12, 3);                 // jumlah sesuai satuan yang diinput
            $table->string('satuan', 20);                     // nama satuan yang diinput
            $table->decimal('isi', 12, 3)->default(1);        // isi satuan itu (dalam satuan terkecil)
            $table->decimal('qty', 12, 3);                    // perubahan stok dalam satuan terkecil
            $table->decimal('stok_sebelum', 12, 3);
            $table->decimal('stok_sesudah', 12, 3);
            $table->decimal('harga_beli', 12, 2)->nullable(); // per satuan yang diinput
            $table->string('catatan')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};