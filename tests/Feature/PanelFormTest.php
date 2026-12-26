<?php

use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Movies\Pages\CreateMovie;
use App\Filament\Resources\Movies\Pages\EditMovie;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Models\Movie;
use App\Models\Post;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    $this->actingAs($this->admin = User::factory()->create(['name' => 'Redaksi Uji', 'role' => 'admin']));
});

function panelPost(array $values = []): Post
{
    return Post::create($values + ['author_id' => test()->admin->id, 'type' => 'article', 'title' => 'Kabar', 'slug' => 'kabar', 'content' => 'Isi', 'status' => 'published']);
}

test('mengubah judul film tidak mengubah tautannya', function () {
    $movie = Movie::create(['title' => 'Judul Lama', 'slug' => 'judul-lama', 'duration' => 90, 'age' => '13+']);

    Livewire::test(EditMovie::class, ['record' => $movie->id])->set('data.title', 'Judul Baru')->call('save')->assertHasNoFormErrors();

    expect($movie->fresh()->only(['title', 'slug']))->toBe(['title' => 'Judul Baru', 'slug' => 'judul-lama']);
});

test('tautan film baru tetap dibuat dari judulnya', function () {
    Livewire::test(CreateMovie::class)->set('data.title', 'Film Baru')->assertSet('data.slug', 'film-baru');
});

test('artikel terjadwal diberi label dan waktu terbitnya', function () {
    panelPost(['scheduled_at' => '2026-12-30 08:15:00']);

    Livewire::test(ListPosts::class)->assertSee('Scheduled')->assertSee('30 Dec, 08:15');
});

test('artikel lain tidak diberi label terjadwal', function (string $status) {
    panelPost(['status' => $status]);

    Livewire::test(ListPosts::class)->assertSee(ucfirst($status))->assertDontSee('Scheduled');
})->with(['draft', 'published', 'archived']);

test('halaman artikel menampilkan nama penulisnya saja', function () {
    panelPost();
    auth()->logout();

    $this->get(route('posts.show', 'kabar'))->assertInertia(fn (Assert $page) => $page->component('Posts/Show', false)
        ->where('post.author', ['id' => $this->admin->id, 'name' => 'Redaksi Uji']));
});

test('pesanan tidak bisa dibuat dari panel, karena kursi, promo, dan poinnya hanya diperiksa di checkout', function () {
    expect(BookingResource::hasPage('create'))->toBeFalse();
    $this->get('/admin/bookings/create')->assertNotFound();
    Livewire::test(ListBookings::class)->assertActionDoesNotExist('create');
});
