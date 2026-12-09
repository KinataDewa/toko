<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_units', function (Blueprint $table) {
            // harga grosir per satuan, kosong = tidak ada harga grosir
            $table->decimal('harga_grosir', 14, 2)->nullable()->after('isi');
        });
    }

    public function down(): void
    {
        Schema::table('product_units', function (Blueprint $table) {
            $table->dropColumn('harga_grosir');
        });
    }
};