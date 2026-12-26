<?php

namespace App\Http\Controllers;

use App\Models\Movie;
use App\Models\Post;
use App\Services\BookingPaymentService;
use App\Services\SeatService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MovieController extends Controller
{
    // Halaman ALL FILM + FILTER TANGGAL
    public function index(Request $request): Response
    {
        $query = Movie::query()->with('categories');

        if ($request->has('date') && $request->date != '') {
            $filterDate = $request->date;
            $query->whereHas('showtimes', function ($q) use ($filterDate) {
                $q->where('show_date', $filterDate);
            });
        }

        $movies = $query->latest()->paginate(12)->withQueryString();

        return Inertia::render('Movies/Index', [
            'movies' => $movies,
            'selectedDate' => $request->date,
        ]);
    }

    // Halaman DETAIL FILM
    public function show(Movie $movie, SeatService $seats, BookingPaymentService $bookingPayment): Response
    {
        // Kursi yang batas bayarnya sudah lewat dilepas dulu, supaya sisa kursinya sama dengan di denah
        $bookingPayment->expireStale();

        // Eager load data relasi yang dibutuhkan
        $movie->load([
            'categories',
            // Ambil jadwal tayang kedepan, urutkan tanggal & jam mulai, sekalian studionya
            'showtimes' => function ($query) {
                $query->with('studio')
                    ->where(function ($q) {
                        // Logika 1: Ambil yang tanggalnya besok-besok (aman)
                        $q->where('show_date', '>', now()->toDateString())
                            // Logika 2: Atau yang tanggalnya hari ini, tapi BELUM SELESAI
                            ->orWhere(function ($q2) {
                                $q2->where('show_date', now()->toDateString())
                                    ->where('end_time', '>', now()->toTimeString());
                            });
                    })
                    ->orderBy('show_date')
                    ->orderBy('start_time');
            }
        ]);

        $seats->fillSeatsLeft($movie->showtimes);

        // Cek apakah user login dan apakah film ini ada di list favoritnya
        $movie->is_favorited = auth()->check()
            ? auth()->user()->favorites()->where('movie_id', $movie->id)->exists()
            : false;

        // Kelompokkan jadwal tayang berdasarkan TANGGAL biar gampang dirender di React
        $groupedShowtimes = $movie->showtimes->groupBy('show_date');

        // TAMBAHKAN INI: Cari artikel/promo yang terkait dengan film ini
        $relatedPosts = Post::where('movie_id', $movie->id) // $movie didapat dari query filmmu di atas
            ->where('status', 'published')
            ->latest('published_at')
            ->take(4) // Ambil maksimal 4 artikel
            ->get();

        // Kirim data ke React (Pages/Movies/Show.tsx)
        return Inertia::render('Movies/Show', [
            'movie' => $movie,
            'groupedShowtimes' => $groupedShowtimes,
            'relatedPosts' => $relatedPosts, // Kirim ke React
        ]);
    }
}
