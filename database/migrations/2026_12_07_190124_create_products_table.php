<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('kategori', 20)->default('sembako'); // rokok | sembako
            $table->string('barcode')->nullable()->unique();
            $table->string('satuan_dasar', 20)->default('bungkus'); // satuan terkecil: bungkus/pcs/kg
            $table->boolean('boleh_desimal')->default(false);       // true untuk barang timbangan
            $table->decimal('stok', 12, 3)->default(0);             // selalu dalam satuan dasar
            $table->decimal('stok_minimum', 12, 3)->default(0);
            $table->decimal('harga_beli', 12, 2)->default(0);       // per satuan dasar
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
