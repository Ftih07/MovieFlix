<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pesanan snack menyusul. Isinya baru disalin ke booking_products setelah Midtrans menyatakan lunas.
     */
    public function up(): void
    {
        Schema::create('snack_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->string('order_code')->unique(); // order_id di Midtrans, diawali SNCK-
            $table->json('items'); // [{product_id, quantity, price}], harga saat memesan
            $table->unsignedInteger('total_amount');
            $table->enum('status', ['pending', 'paid', 'failed'])->default('pending');
            $table->string('payment_type')->nullable();
            $table->string('midtrans_transaction_id')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('snack_orders');
    }
};
