<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pesanan snack yang dibeli menyusul untuk booking yang sudah lunas. */
class SnackOrder extends Model
{
    /** Awalan order_code, supaya webhook bisa membedakannya dari booking tiket. */
    public const CODE_PREFIX = 'SNCK-';

    protected $fillable = [
        'booking_id',
        'order_code',
        'items',
        'total_amount',
        'status',
        'payment_type',
        'midtrans_transaction_id',
        'paid_at',
    ];

    protected $casts = [
        'items' => 'array',
        'total_amount' => 'integer',
        'paid_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
