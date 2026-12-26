<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catatan setiap tool yang diminta LLM, termasuk yang ditolak. Tanpa data pelanggan.
     */
    public function up(): void
    {
        Schema::create('agent_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_run_id')->constrained('agent_runs')->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('tool');
            $table->json('arguments')->nullable(); // null bila argumen dari LLM tidak terbaca
            $table->json('result')->nullable();
            $table->string('status'); // Lihat konstanta di AgentStep
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamps();

            $table->unique(['agent_run_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_steps');
    }
};
