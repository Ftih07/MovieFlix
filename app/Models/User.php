<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'role',
        'profile_image',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
        'facebook_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // RELASI KE BOOKINGS (1 User punya Banyak Booking)
    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function favorites()
    {
        return $this->belongsToMany(Movie::class, 'favorites')->withTimestamps();
    }

    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function getActivePointsAttribute()
    {
        return $this->point_balance;
    }

    // =======================================================
    // RELASI UNTUK FITUR POSTS / ARTIKEL
    // =======================================================

    /**
     * Mendapatkan semua artikel yang di-like oleh user ini
     */
    public function likedPosts()
    {
        return $this->belongsToMany(Post::class, 'post_likes')->withPivot('created_at');
    }

    /**
     * Mendapatkan semua artikel yang di-save/bookmark oleh user ini
     */
    public function savedPosts()
    {
        return $this->belongsToMany(Post::class, 'post_saves')->withPivot('created_at');
    }

    /**
     * Mendapatkan semua komentar yang pernah ditulis user ini
     */
    public function postComments()
    {
        return $this->hasMany(PostComment::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Cuma user dengan role 'admin' yang boleh masuk!
        return $this->role === 'admin';
    }
}
