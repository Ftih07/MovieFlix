<?php

use App\Models\Movie;
use App\Models\User;

test('demo-accounts creates the three accounts and leaves other data untouched', function () {
    $existing = User::factory()->create(['email' => 'pemilik@example.com']);
    $movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);

    $this->artisan('movieflix:demo-accounts', ['--force' => true])->assertSuccessful();

    expect(User::where('email', 'admin@movieflix.test')->value('role'))->toBe('admin')
        ->and(User::where('email', 'penonton1@movieflix.test')->value('role'))->toBe('customer')
        ->and(User::count())->toBe(4)
        ->and(User::find($existing->id)->password)->toBe($existing->password)
        ->and(Movie::find($movie->id))->not->toBeNull();
});

test('demo-accounts resets the password of an existing demo account without duplicating it', function () {
    $this->artisan('movieflix:demo-accounts', ['--force' => true])->assertSuccessful();
    $before = User::where('email', 'admin@movieflix.test')->first();

    $this->artisan('movieflix:demo-accounts', ['--force' => true])->assertSuccessful();
    $after = User::where('email', 'admin@movieflix.test')->first();

    expect(User::where('email', 'admin@movieflix.test')->count())->toBe(1)
        ->and($after->id)->toBe($before->id)
        ->and($after->password)->not->toBe($before->password);
});

test('demo-accounts aborts without changes when not confirmed', function () {
    $this->artisan('movieflix:demo-accounts')
        ->expectsConfirmation('Lanjutkan?', 'no')
        ->assertFailed();

    expect(User::count())->toBe(0);
});
