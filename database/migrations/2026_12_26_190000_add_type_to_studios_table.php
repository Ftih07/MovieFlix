<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studios', function (Blueprint $table) {
            $table->string('type', 30)->default('Reguler');
        });

        // Studio demo yang sudah ada; studio lain diisi admin
        DB::table('studios')->where('name', 'Studio 3 Premiere')->update(['type' => 'Premiere']);
    }

    public function down(): void
    {
        Schema::table('studios', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
