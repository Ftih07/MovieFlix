<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\PostComment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Penghapusan akun oleh pemiliknya sendiri. */
class AccountService
{
    /** Domain .invalid tidak pernah ada, jadi alamatnya tidak bisa milik orang lain. */
    public const CLOSED_EMAIL_SUFFIX = '@akun-dihapus.invalid';

    public function __construct(private BookingPaymentService $payments) {}

    /**
     * Akun yang pernah memesan tidak dihapus barisnya, karena pesanannya ikut hilang dari omzet. Data pribadinya yang dihapus.
     *
     * @throws ValidationException bila masih ada pesanan yang berjalan
     */
    public function close(User $user): void
    {
        $this->payments->expireStale();
        $image = $user->profile_image;

        DB::transaction(function () use ($user) {
            // Checkout mengunci akun yang sama, jadi pesanan baru tidak bisa menyelip
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($this->hasActiveBooking($user)) {
                throw ValidationException::withMessages([
                    'password' => 'Akun belum bisa dihapus, karena masih ada pesanan yang belum dibayar atau tiket yang belum lewat jadwalnya.',
                ]);
            }

            if ($user->deletionProblem() === null) {
                $user->delete();

                return;
            }

            $user->favorites()->detach();
            $user->likedPosts()->detach();
            $user->savedPosts()->detach();
            $user->postComments()->withTrashed()->get()->each(fn (PostComment $comment) => $comment->forceDelete());
            $user->forceFill([
                'name' => 'Akun dihapus',
                'email' => "dihapus-{$user->id}".self::CLOSED_EMAIL_SUFFIX,
                'email_verified_at' => null,
                'password' => Str::random(60),
                'profile_image' => null,
            ])->save();
            $user->revokeAccess();
        });

        // Foto dari akun sosial berupa tautan
        if ($image && ! str_starts_with($image, 'http')) {
            Storage::disk('public')->delete($image);
        }
    }

    private function hasActiveBooking(User $user): bool
    {
        return $user->bookings()->whereIn('status', ['pending', 'paid'])->with('showtime')->get()
            ->contains(fn (Booking $booking) => $booking->status === 'pending' || ! $booking->showtime->hasEnded());
    }
}
