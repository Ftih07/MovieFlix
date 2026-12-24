<?php

use App\Models\Movie;
use App\Models\Post;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/** Pengguna dengan semua kolom pribadi terisi. */
function userWithPrivateData(string $name): User
{
    $user = User::factory()->create(['name' => $name, 'profile_image' => 'avatars/'.$name.'.jpg']);
    $user->forceFill([
        'google_id' => 'google-'.$name,
        'facebook_id' => 'facebook-'.$name,
        'point_balance' => 1500,
    ])->save();

    return $user;
}

test('halaman artikel hanya mengirim id, nama, dan foto penulis komentar serta balasan', function () {
    $commenter = userWithPrivateData('komentator');
    $replier = userWithPrivateData('pembalas');
    $post = Post::create([
        'author_id' => User::factory()->create()->id,
        'title' => 'Artikel Uji',
        'slug' => 'artikel-uji',
        'content' => 'Isi',
        'type' => 'article',
        'status' => 'published',
    ]);
    $comment = $post->comments()->create(['user_id' => $commenter->id, 'content' => 'Komentar', 'is_approved' => true]);
    $post->comments()->create([
        'user_id' => $replier->id,
        'parent_id' => $comment->id,
        'content' => 'Balasan',
        'is_approved' => true,
    ]);

    $this->get(route('posts.show', 'artikel-uji'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Posts/Show', false)
            ->where('post.comments.0.user', $commenter->only('id', 'name', 'profile_image'))
            ->where('post.comments.0.replies.0.user', $replier->only('id', 'name', 'profile_image')));
});

test('model user tidak pernah menyertakan ID login sosial saat diubah menjadi JSON', function () {
    expect(userWithPrivateData('sosial')->fresh()->toArray())
        ->not->toHaveKeys(['google_id'])
        ->not->toHaveKeys(['facebook_id'])
        ->not->toHaveKeys(['password'])
        ->not->toHaveKeys(['remember_token']);
});

test('halaman checkout tetap menerima saldo poin tanpa ID login sosial', function () {
    $user = userWithPrivateData('pembeli');
    $showtime = Showtime::create([
        'movie_id' => Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 20])->id,
        'show_date' => now()->addDay()->toDateString(),
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);

    $this->actingAs($user->fresh())
        ->get(route('booking.snacks', ['showtime' => $showtime, 'seats' => ['A1']]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Booking/SnackSelection', false)
            ->where('auth.user.point_balance', 1500)
            ->where('auth.user.email', $user->email)
            ->where('auth.user.profile_image', $user->profile_image)
            ->missing('auth.user.google_id')
            ->missing('auth.user.facebook_id')
            ->missing('auth.user.password'));
});
