<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('telepon', 30)->nullable();
            $table->string('alamat')->nullable();
            $table->decimal('limit_kasbon', 14, 2)->nullable(); // kosong = tanpa batas
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->index('nama');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('user_id')->constrained('customers')->nullOnDelete();
            $table->decimal('piutang', 14, 2)->default(0)->after('kembalian'); // sisa utang transaksi kasbon ini
        });

        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('jumlah', 14, 2);
            $table->string('metode', 20)->default('tunai');   // tunai | qris | transfer
            $table->string('status', 20)->default('selesai'); // selesai | batal
            $table->string('catatan')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        // pembayaran cicilan dialokasikan ke transaksi kasbon paling lama dulu
        Schema::create('debt_payment_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debt_payment_id')->constrained('debt_payments')->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->decimal('jumlah', 14, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payment_sales');
        Schema::dropIfExists('debt_payments');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('piutang');
        });

        Schema::dropIfExists('customers');
    }
};