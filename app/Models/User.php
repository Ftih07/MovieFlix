<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use GuardsDeletion, HasFactory, Notifiable;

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

    /** Pembeli tetap bisa menghapus akunnya sendiri lewat AccountService, yang menyisakan pesanannya tanpa data pribadi. */
    public function deletionProblem(): ?string
    {
        return match (true) {
            $this->bookings()->exists() => 'Akun ini punya riwayat pesanan, jadi tidak bisa dihapus.',
            Post::where('author_id', $this->id)->exists() => 'Akun ini penulis artikel, dan artikelnya akan ikut terhapus. Pindahkan artikelnya ke penulis lain dulu.',
            default => null,
        };
    }

    /**
     * Cabut semua cara masuk selain password: tautan Google dan Facebook, "Remember me", dan sesi yang masih terbuka.
     */
    public function revokeAccess(): void
    {
        $this->forceFill([
            'google_id' => null,
            'facebook_id' => null,
            'remember_token' => Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $this->id)->delete();
        }
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Cuma user dengan role 'admin' yang boleh masuk!
        return $this->role === 'admin';
    }
}
