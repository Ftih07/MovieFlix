<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Email ke pembeli tentang pesanannya. Selalu lewat antrean, dan tidak pernah menggagalkan perubahan datanya. */
class BuyerMail
{
    /** Di dalam transaksi, email baru dikirim setelah datanya benar-benar tersimpan. */
    public static function send(User $buyer, Mailable $mail): void
    {
        // Alamat pengganti dari akun yang sudah dihapus pemiliknya
        if (str_ends_with($buyer->email, AccountService::CLOSED_EMAIL_SUFFIX)) {
            return;
        }

        // Akun demo memakai alamat .test yang pasti terpental, dan pentalannya merusak reputasi pengirim
        if (app()->isProduction() && str_ends_with($buyer->email, '.test')) {
            return;
        }

        // Pesanannya tetap ada di riwayat, jadi masalah email cukup dicatat
        DB::afterCommit(fn () => rescue(fn () => Mail::to($buyer->email)->queue($mail)));
    }
}
