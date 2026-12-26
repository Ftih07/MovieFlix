<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Isi promo setelah diubah admin; null bila disetujui apa adanya. Usulan asli tetap di payload.
     */
    public function up(): void
    {
        Schema::table('agent_proposals', function (Blueprint $table) {
            $table->json('final_payload')->nullable()->after('payload');
        });
    }

    public function down(): void
    {
        Schema::table('agent_proposals', function (Blueprint $table) {
            $table->dropColumn('final_payload');
        });
    }
};
