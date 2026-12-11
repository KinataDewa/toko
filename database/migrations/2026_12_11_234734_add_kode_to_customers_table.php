<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('kode', 20)->nullable()->unique()->after('id');
        });

        // beri kode ke pelanggan yang sudah ada, urut dari yang paling lama
        DB::table('customers')->orderBy('id')->get(['id'])->each(function ($c) {
            DB::table('customers')->where('id', $c->id)->update([
                'kode' => 'PLG-' . str_pad((string) $c->id, 4, '0', STR_PAD_LEFT),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['kode']);
            $table->dropColumn('kode');
        });
    }
};