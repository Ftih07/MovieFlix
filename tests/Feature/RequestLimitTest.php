<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

afterEach(fn () => MT_Tests::reset());

function limitedShow(): Showtime
{
    return Showtime::create([
        'movie_id' => Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 20])->id,
        'show_date' => now()->addDay()->toDateString(), 'start_time' => '12:00:00', 'end_time' => '14:00:00', 'price' => 50000,
    ]);
}

function signUp(int $number): TestResponse
{
    $response = test()->from(route('register'))->post('/register', [
        'name' => 'Pendaftar', 'email' => "pendaftar{$number}@example.test",
        'password' => 'kata-sandi-uji', 'password_confirmation' => 'kata-sandi-uji',
    ]);
    auth()->logout();

    return $response;
}

// ---------- S-17 ----------

test('tamu tidak bisa menghitung harga, dengan atau tanpa poin', function (bool $usePoints) {
    $this->postJson(route('booking.calculate', limitedShow()), ['seats' => ['A1'], 'use_points' => $usePoints])->assertUnauthorized();
})->with([true, false]);

test('hitung harga dibatasi per akun tanpa menghabiskan jatah rute lain', function () {
    $showtime = limitedShow();
    $this->actingAs($user = User::factory()->create());
    $calculate = fn () => $this->postJson(route('booking.calculate', $showtime), ['seats' => ['A1']]);
    foreach (range(1, 60) as $i) {
        $calculate()->assertOk();
    }

    $calculate()->assertTooManyRequests()->assertJsonPath('message', 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.');

    // Konfirmasi pembayaran harus tetap jalan
    MT_Tests::fakeSnapToken();
    $booking = Booking::create([
        'user_id' => $user->id, 'showtime_id' => $showtime->id, 'booking_code' => 'MVX-UJI-1', 'total_amount' => 50000, 'status' => 'paid',
    ]);
    $this->postJson(route('history.confirm', $booking))->assertOk();
    $this->actingAs(User::factory()->create());
    $calculate()->assertOk();
});

// ---------- S-26 ----------

test('pendaftaran akun dibatasi per alamat IP dengan pesan di formulir', function () {
    foreach (range(1, 5) as $number) {
        signUp($number)->assertRedirect(route('verification.notice'));
    }

    signUp(6)->assertRedirect(route('register'))->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.']);
    expect(User::count())->toBe(5);

    $this->travel(61)->seconds();
    signUp(7)->assertRedirect(route('verification.notice'));
});

test('komentar dibatasi per akun', function () {
    $post = Post::create(['author_id' => User::factory()->create()->id, 'title' => 'Artikel', 'slug' => 'artikel', 'content' => 'Isi', 'type' => 'article', 'status' => 'published']);
    $this->actingAs(User::factory()->create());
    $comment = fn () => $this->from(route('posts.show', 'artikel'))->post(route('posts.comment', $post), ['content' => 'Halo']);
    foreach (range(1, 10) as $i) {
        $comment()->assertSessionHasNoErrors();
    }

    $comment()->assertRedirect(route('posts.show', 'artikel'))->assertSessionHasErrors('content');
    expect(PostComment::count())->toBe(10);
});

test('webhook tidak membocorkan pesan kesalahan dari dalam', function (int $status, bool $reported) {
    Exceptions::fake();
    MT_Tests::$stubHttp = true;
    MT_Tests::$stubHttpStatus = $status;
    MT_Tests::$stubHttpResponse = (string) json_encode(['status_code' => (string) $status, 'status_message' => 'rincian rahasia']);

    $this->postJson(route('midtrans.webhook'), ['transaction_id' => 'trx-uji'])
        ->assertStatus(400)
        ->assertExactJson(['message' => 'Status transaksi tidak bisa diperiksa']);

    // ID karangan cukup ditolak, supaya orang luar tidak bisa memenuhi log
    $reported ? Exceptions::assertReportedCount(1) : Exceptions::assertNothingReported();
})->with(['Midtrans bermasalah' => [500, true], 'transaksi tidak dikenal' => [404, false]]);
