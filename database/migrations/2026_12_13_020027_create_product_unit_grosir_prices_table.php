<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_unit_grosir_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_unit_id')->constrained('product_units')->cascadeOnDelete();
            $table->decimal('min_qty', 12, 3);
            $table->decimal('harga', 12, 2);
            $table->timestamps();

            $table->index(['product_unit_id', 'min_qty']);
        });

        // harga grosir tunggal yang sudah ada jadi tingkat pertama (berlaku berapa pun jumlahnya)
        DB::table('product_units')->whereNotNull('harga_grosir')->orderBy('id')->each(function ($u) {
            DB::table('product_unit_grosir_prices')->insert([
                'product_unit_id' => $u->id,
                'min_qty' => 1,
                'harga' => $u->harga_grosir,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_unit_grosir_prices');
    }
};