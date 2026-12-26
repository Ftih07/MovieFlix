<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Illuminate\Database\Eloquent\Model;

class Movie extends Model
{
    use GuardsDeletion;

    protected $guarded = ['id'];

    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }
    /** Jadwal yang masih berlaku; dipakai halaman penonton. */
    public function showtimes()
    {
        return $this->hasMany(Showtime::class)->active();
    }
    public function favoritedBy()
    {
        return $this->belongsToMany(User::class, 'favorites');
    }

    public function deletionProblem(): ?string
    {
        return Showtime::where('movie_id', $this->id)->whereHas('bookings')->exists()
            ? 'Film ini sudah punya pesanan, jadi tidak bisa dihapus.'
            : null;
    }
}
