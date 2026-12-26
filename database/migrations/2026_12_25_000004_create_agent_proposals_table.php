<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Usulan agen yang menunggu keputusan admin. Promonya baru dibuat setelah disetujui.
     */
    public function up(): void
    {
        Schema::create('agent_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_run_id')->constrained('agent_runs')->cascadeOnDelete();
            $table->string('type');
            $table->json('payload'); // Usulan asli, tidak pernah diubah
            $table->json('evidence'); // Angka dari server saat usulan dibuat
            $table->text('reason');
            $table->string('status')->default('pending'); // Lihat konstanta di AgentProposal
            $table->dateTime('expires_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->nullableMorphs('result'); // Promo atau artikel yang dibuat
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_proposals');
    }
};
