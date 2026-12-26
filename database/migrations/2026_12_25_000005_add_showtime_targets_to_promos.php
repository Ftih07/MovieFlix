<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Promo yang hanya berlaku di jadwal tertentu. Promo lama tetap berlaku di semua jadwal.
     */
    public function up(): void
    {
        Schema::table('promos', function (Blueprint $table) {
            // Penanda terpisah, supaya promo tidak berlaku di semua jadwal setelah jadwal targetnya dihapus
            $table->boolean('targets_showtimes')->default(false)->after('is_active');
        });

        Schema::create('promo_showtime', function (Blueprint $table) {
            $table->foreignId('promo_id')->constrained('promos')->cascadeOnDelete();
            $table->foreignId('showtime_id')->constrained('showtimes')->cascadeOnDelete();
            $table->primary(['promo_id', 'showtime_id']);
        });
    }

    public function down(): void
    {
        // Tanpa penandanya, promo bertarget akan berlaku di semua jadwal
        DB::table('promos')->where('targets_showtimes', true)->update(['end_date' => now()->subMinute(), 'is_active' => false]);

        Schema::dropIfExists('promo_showtime');
        Schema::table('promos', function (Blueprint $table) {
            $table->dropColumn('targets_showtimes');
        });
    }
};
