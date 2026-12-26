<?php

use App\Filament\Resources\BookingProducts\Pages\ListBookingProducts;
use App\Filament\Resources\Bookings\Pages\EditBooking;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Movies\Pages\EditMovie;
use App\Filament\Resources\Movies\Pages\ListMovies;
use App\Filament\Resources\ProductCategories\Pages\ListProductCategories;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Studios\Pages\EditStudio;
use App\Filament\Resources\Studios\Pages\ListStudios;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Mail\TicketPaid;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\BuyerMail;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $this->studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $this->category = ProductCategory::create(['name' => 'Camilan']);
    $this->product = Product::create(['product_category_id' => $this->category->id, 'name' => 'Berondong', 'price' => 20000]);
    // Sudah tayang kemarin
    $this->showtime = guardShowtime('2026-12-24');
});

function guardShowtime(string $date): Showtime
{
    return Showtime::create(['movie_id' => test()->movie->id, 'studio_id' => test()->studio->id, 'show_date' => $date,
        'start_time' => '14:00:00', 'end_time' => '16:00:00', 'price' => 40000]);
}

/** Pesanan dengan satu tiket dan satu snack. */
function guardBooking(string $status = 'paid', ?User $user = null, ?Showtime $showtime = null): Booking
{
    $booking = Booking::create(['user_id' => ($user ?? User::factory()->create())->id, 'showtime_id' => ($showtime ?? test()->showtime)->id,
        'booking_code' => Str::random(12), 'subtotal_amount' => 60000, 'total_amount' => 60000, 'status' => $status]);
    $booking->tickets()->create(['ticket_code' => Str::random(12), 'seat_code' => 'A1']);
    $booking->bookingProducts()->create(['product_id' => test()->product->id, 'quantity' => 1, 'price' => 20000]);

    return $booking;
}

function closeAccount(User $user)
{
    return test()->actingAs($user)->from('/settings/profile')->delete('/settings/profile', ['password' => 'password']);
}

test('data yang menyimpan riwayat pesanan tidak bisa dihapus', function (Closure $record) {
    $booking = guardBooking();

    expect($record($booking)->delete())->toBeFalse()
        ->and($booking->fresh())->not->toBeNull()
        ->and($booking->tickets()->count())->toBe(1)
        ->and($booking->bookingProducts()->count())->toBe(1);
})->with([
    'film' => [fn () => test()->movie],
    'studio' => [fn () => test()->studio],
    'jadwal' => [fn () => test()->showtime],
    'produk' => [fn () => test()->product],
    'kategori produk' => [fn () => test()->category],
    'pembeli' => [fn (Booking $booking) => $booking->user],
    'pesanan lunas' => [fn (Booking $booking) => $booking],
    'tiketnya' => [fn (Booking $booking) => $booking->tickets()->first()],
    'snacknya' => [fn (Booking $booking) => $booking->bookingProducts()->first()],
]);

test('jadwal yang dibatalkan tetap menjaga film dan studionya', function () {
    guardBooking('canceled');
    $this->showtime->update(['canceled_at' => now()]);

    expect($this->movie->delete())->toBeFalse()->and($this->studio->delete())->toBeFalse();
});

test('data tanpa pesanan tetap bisa dihapus', function () {
    $buyer = User::factory()->create();

    foreach ([$this->product, $this->category, $this->movie, $this->studio, $buyer] as $record) {
        expect($record->delete())->toBeTrue()->and($record->fresh())->toBeNull();
    }
});

test('hanya pesanan yang gagal atau kedaluwarsa yang bisa dihapus', function (string $status, bool $deletable) {
    $booking = guardBooking($status);

    expect($booking->tickets()->first()->delete())->toBe($deletable)->and($booking->delete())->toBe($deletable);
})->with([['pending', false], ['paid', false], ['canceled', false], ['failed', true], ['expired', true]]);

test('panel menjelaskan kenapa datanya tidak bisa dihapus', function (string $page, Closure $record, string $reason) {
    $booking = guardBooking();
    $record = $record($booking);

    Livewire::actingAs($this->admin)->test($page, ['record' => $record->getRouteKey()])->callAction('delete')->assertNotified($record->deletionProblem());
    expect($record->fresh())->not->toBeNull()->and($record->deletionProblem())->toContain($reason);
})->with([
    'film' => [EditMovie::class, fn () => test()->movie, 'sudah punya pesanan'],
    'studio' => [EditStudio::class, fn () => test()->studio, 'sudah punya pesanan'],
    'produk' => [EditProduct::class, fn () => test()->product, 'sudah pernah dibeli'],
    'pesanan' => [EditBooking::class, fn (Booking $booking) => $booking, 'gagal atau kedaluwarsa'],
]);

test('hapus beberapa sekaligus melewati data yang punya pesanan', function (string $page, Closure $records) {
    $booking = guardBooking();
    /** @var array<int, Model> $records */
    $records = $records($booking);

    Livewire::actingAs($this->admin)->test($page)->callTableBulkAction('delete', $records);
    app(NotificationMailbox::class)->flush();
    Livewire::test(Notifications::class)->call('pullNotifications')->assertSee('1 data masih dipakai atau punya riwayat pesanan, jadi tidak dihapus.');
    expect($records[0]->fresh())->not->toBeNull()->and($booking->fresh())->not->toBeNull();

    if (isset($records[1])) {
        expect($records[1]->fresh())->toBeNull();
    }
})->with([
    'film' => [ListMovies::class, fn () => [test()->movie, Movie::create(['title' => 'Film Lain', 'slug' => 'film-lain', 'duration' => 90])]],
    'studio' => [ListStudios::class, fn () => [test()->studio, Studio::create(['name' => 'Studio Lain', 'capacity' => 10])]],
    'produk' => [ListProducts::class, fn () => [test()->product, Product::create(['product_category_id' => test()->category->id, 'name' => 'Teh', 'price' => 5000])]],
    'kategori produk' => [ListProductCategories::class, fn () => [test()->category, ProductCategory::create(['name' => 'Minuman'])]],
    'pengguna' => [ListUsers::class, fn (Booking $booking) => [$booking->user, User::factory()->create()]],
    'pesanan' => [ListBookings::class, fn (Booking $booking) => [$booking, guardBooking('failed')]],
    'tiket' => [ListTickets::class, fn (Booking $booking) => [$booking->tickets()->first()]],
    'snack' => [ListBookingProducts::class, fn (Booking $booking) => [$booking->bookingProducts()->first()]],
]);

test('penulis artikel tidak bisa dihapus dari panel', function () {
    $author = User::factory()->create(['role' => 'admin']);
    $post = Post::create(['author_id' => $author->id, 'title' => 'Kabar', 'slug' => 'kabar', 'content' => '<p>Isi</p>', 'type' => 'article', 'status' => 'published']);

    Livewire::actingAs($this->admin)->test(ListUsers::class)->callTableAction('delete', $author)->assertNotified($author->deletionProblem());
    expect($author->fresh())->not->toBeNull()->and($post->fresh())->not->toBeNull();
});

test('akun yang pernah memesan dihapus tanpa menghapus riwayat penjualannya', function () {
    Storage::disk('public')->put('avatars/lama.jpg', 'foto');
    $user = User::factory()->create(['name' => 'Pembeli Uji', 'email' => 'pembeli@example.com', 'profile_image' => 'avatars/lama.jpg']);
    $user->forceFill(['google_id' => 'g-1', 'facebook_id' => 'f-1'])->save();
    $user->favorites()->attach($this->movie->id);
    $post = Post::create(['author_id' => $this->admin->id, 'title' => 'Kabar', 'slug' => 'kabar', 'content' => '<p>Isi</p>', 'type' => 'article', 'status' => 'published']);
    $comment = PostComment::create(['post_id' => $post->id, 'user_id' => $user->id, 'content' => 'Halo dari saya']);
    $booking = guardBooking(user: $user);

    closeAccount($user)->assertSessionHasNoErrors()->assertRedirect('/');

    $this->assertGuest();
    $closed = $booking->fresh()->user;
    expect($booking->fresh()->status)->toBe('paid')
        ->and($closed->name)->toBe('Akun dihapus')
        ->and($closed->only(['google_id', 'facebook_id', 'profile_image', 'email_verified_at']))->each->toBeNull()
        ->and($closed->email)->not->toContain('pembeli')
        ->and($closed->favorites()->count())->toBe(0)
        ->and(PostComment::withTrashed()->find($comment->id))->toBeNull();
    Storage::disk('public')->assertMissing('avatars/lama.jpg');
    // Alamatnya bisa dipakai mendaftar lagi, dan password lamanya tidak berlaku
    expect(User::where('email', 'pembeli@example.com')->exists())->toBeFalse()
        ->and(auth()->attempt(['email' => $closed->email, 'password' => 'password']))->toBeFalse();
});

test('akun dengan pesanan yang masih berjalan belum bisa dihapus', function (string $status, string $date) {
    $user = User::factory()->create();
    guardBooking($status, $user, guardShowtime($date));

    closeAccount($user)->assertSessionHasErrors('password')->assertRedirect('/settings/profile');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->email)->toBe($user->email);
})->with([
    'belum dibayar' => ['pending', '2026-12-27'],
    'tiket belum dipakai' => ['paid', '2026-12-27'],
    'filmnya sedang diputar' => ['paid', '2026-12-25'],
]);

test('pesanan yang batal atau lewat waktu tidak menahan penghapusan akun', function (string $status) {
    $user = User::factory()->create();
    $booking = guardBooking($status, $user, guardShowtime('2026-12-27'));
    $this->travel(30)->minutes();

    closeAccount($user)->assertSessionHasNoErrors();

    expect($booking->fresh()->user->name)->toBe('Akun dihapus');
})->with(['canceled', 'failed', 'pending']);

test('foto akun tanpa pesanan ikut terhapus', function () {
    Storage::disk('public')->put('avatars/lama.jpg', 'foto');
    $user = User::factory()->create(['profile_image' => 'avatars/lama.jpg']);

    closeAccount($user)->assertSessionHasNoErrors();

    expect($user->fresh())->toBeNull();
    Storage::disk('public')->assertMissing('avatars/lama.jpg');
});

test('akun yang sudah dihapus tidak dikirimi email', function () {
    $user = User::factory()->create();
    $booking = guardBooking(user: $user);
    closeAccount($user);

    BuyerMail::send($user->fresh(), new TicketPaid($booking->fresh()));

    Mail::assertNothingOutgoing();
});
