<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointTransaction extends Model
{
    protected $fillable = [
        'user_id',
        'booking_id',
        'type',
        'amount',
        'balance',
        'expired_at'
    ];

    protected $casts = [
        'expired_at' => 'datetime',
    ];

    /** Poin yang sudah lewat masa berlakunya, tetapi belum dihanguskan PromoService::expirePoints(). */
    public function scopeStale(Builder $query): void
    {
        $query->where('type', 'earned')->where('balance', '>', 0)->where('expired_at', '<=', now());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
