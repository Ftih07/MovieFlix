<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use GuardsDeletion;

    protected $guarded = ['id'];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function deletionProblem(): ?string
    {
        return $this->booking->deletionProblem();
    }
}
