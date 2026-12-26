<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;


use App\Http\Controllers\MovieController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\PostController;

use App\Http\Controllers\SnackController;

use App\Http\Controllers\Auth\SocialiteController;

// Auth Google - Facebook
Route::middleware('guest')->group(function () {
    Route::get('/auth/{provider}/redirect', [SocialiteController::class, 'redirect'])->name('socialite.redirect');
    Route::get('/auth/{provider}/callback', [SocialiteController::class, 'callback'])->name('socialite.callback');
});

// 1. Landing Page
Route::get('/', [HomeController::class, 'index'])->name('home');

// Dibutuhkan Google dan Facebook untuk login sosial
Route::inertia('/privacy', 'Privacy')->name('privacy');

// 2. Data All Film (dengan Filter Tanggal)
Route::get('/movies', [MovieController::class, 'index'])->name('movies.index');

// 3. Detail Film
Route::get('/movies/{movie:slug}', [MovieController::class, 'show'])->name('movies.show');

Route::middleware(['auth', 'verified'])->group(function () {
    // Halaman list film favorit
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');

    // Action buat tambah/hapus favorit (Toggle)
    Route::post('/movies/{movie}/favorite', [FavoriteController::class, 'toggle'])->name('movies.favorite.toggle');
});

// --- LOGIC BOOKING --- //
// 1. Halaman milih kursi (bisa diakses publik)
Route::get('/booking/{showtime}', [BookingController::class, 'show'])->name('booking.show');

// 2. Halaman milih Add-ons F&B (WAJIB LOGIN)
Route::get('/booking/{showtime}/snacks', [BookingController::class, 'snackSelection'])
    ->name('booking.snacks')
    ->middleware('auth');

// 3. Proses checkout & generate Midtrans (WAJIB LOGIN)
Route::post('/booking/{showtime}/checkout', [BookingController::class, 'checkout'])
    ->name('booking.checkout')
    ->middleware(['auth', 'throttle:checkout']);

Route::post('/booking/{showtime}/calculate', [BookingController::class, 'calculateCheckout'])
    ->name('booking.calculate')
    ->middleware(['auth', 'throttle:calculate']);

// --- LOGIC SNACKS --- // 
Route::get('/snacks', [SnackController::class, 'index'])->name('snacks.index');

// --- LOGIC BELI SNACK MENYUSUL --- //
Route::middleware('auth')->group(function () {
    Route::get('/history/{booking}/add-snacks', [BookingController::class, 'addSnackSusulan'])->name('history.add-snacks');
    Route::post('/history/{booking}/checkout-snacks', [BookingController::class, 'checkoutSnackSusulan'])->name('history.checkout-snacks')->middleware('throttle:checkout');
    Route::post('/history/{booking}/confirm', [BookingController::class, 'confirmBooking'])
        ->name('history.confirm')
        ->middleware('throttle:30,1');
    Route::post('/history/{booking}/snack-orders/{snackOrder:order_code}/confirm', [BookingController::class, 'confirmSnackSusulan'])
        ->name('history.confirm-snacks')
        ->middleware('throttle:30,1');
});

// Webhook (Tanpa middleware auth, karena yang ngakses server Midtrans)
Route::post('/midtrans/webhook', [WebhookController::class, 'handle'])->name('midtrans.webhook');

// Halaman History (Wajib login)
Route::get('/history', [HistoryController::class, 'index'])->name('history.index')->middleware('auth');
// --------------------- //

Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/posts/{slug}', [PostController::class, 'show'])->name('posts.show');

// Route yang WAJIB LOGIN (Komentar, Like, Save)
Route::middleware('auth')->group(function () {
    Route::post('/posts/{post}/comment', [PostController::class, 'comment'])->name('posts.comment')->middleware('throttle:comment');
    Route::post('/posts/{post}/like', [PostController::class, 'toggleLike'])->name('posts.like');
    Route::post('/posts/{post}/save', [PostController::class, 'toggleSave'])->name('posts.save');
    Route::get('/my-reading-list', [PostController::class, 'myList'])->name('posts.my-list');
});

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';
