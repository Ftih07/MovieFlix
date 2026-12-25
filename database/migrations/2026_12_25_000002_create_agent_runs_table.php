<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu instruksi admin untuk agen AI, dari antrean sampai ringkasannya.
     */
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // Admin yang meminta
            $table->text('instruction');
            $table->date('date_from');
            $table->date('date_to');
            $table->unsignedTinyInteger('max_discount_percent');
            $table->json('plan')->nullable(); // Langkah dari tool set_plan
            $table->string('status')->default('queued'); // Lihat konstanta di AgentRun
            $table->text('summary')->nullable(); // Kalimat LLM
            $table->json('coverage')->nullable(); // Dari server: jadwal yang diusulkan, terlewat, dan datanya kurang
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->string('error_code')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_runs');
    }
};
