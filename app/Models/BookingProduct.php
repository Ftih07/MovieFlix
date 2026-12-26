<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingProduct extends Model
{
    use GuardsDeletion, HasFactory;

    protected $fillable = [
        'booking_id',
        'product_id',
        'quantity',
        'price',
        'status'
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function deletionProblem(): ?string
    {
        return $this->booking->deletionProblem();
    }
}
