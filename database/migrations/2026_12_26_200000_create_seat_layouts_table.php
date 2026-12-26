<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('map'); // Satu teks per baris; "1" kursi dan "0" lorong
            $table->timestamps();
        });

        Schema::table('studios', function (Blueprint $table) {
            $table->foreignId('seat_layout_id')->nullable()->constrained('seat_layouts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('studios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seat_layout_id');
        });
        Schema::dropIfExists('seat_layouts');
    }
};
