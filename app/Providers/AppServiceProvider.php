<?php

namespace App\Providers;

use App\Services\Agent\LlmClient;
use App\Services\Agent\OpenAiCompatibleClient;
use App\Services\Agent\ToolRegistry;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;

class AppServiceProvider extends ServiceProvider
{
    private const TOO_MANY = 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LlmClient::class, fn () => OpenAiCompatibleClient::fromConfig());
        $this->app->bind(ToolRegistry::class, fn () => ToolRegistry::default());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $json = fn () => response()->json(['message' => self::TOO_MANY], 429);
        // Formulir Inertia menampilkan pesannya di kolom ini, bukan halaman 429
        $field = fn (string $name) => fn () => throw ValidationException::withMessages([$name => self::TOO_MANY]);
        $account = fn (Request $request) => $request->user()?->id ?: $request->ip();

        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by($account($request))->response($json));
        // Dipanggil halaman F&B setiap kali keranjang, kode promo, atau poin berubah
        RateLimiter::for('calculate', fn (Request $request) => Limit::perMinute(60)->by($account($request))->response($json));
        RateLimiter::for('comment', fn (Request $request) => Limit::perMinute(10)->by($account($request))->response($field('content')));
        // Per jam lebih longgar, karena satu jaringan kampus bisa memakai satu alamat IP
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(5)->by('menit:'.$request->ip())->response($field('email')),
            Limit::perHour(30)->by('jam:'.$request->ip())->response($field('email')),
        ]);

        // Tombol hapus di panel menyebut alasannya; lihat Models\Concerns\GuardsDeletion
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->failureNotificationTitle(
            fn (Model $record): ?string => method_exists($record, 'deletionProblem') ? $record->deletionProblem() : null,
        ));
        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action) => $action->missingBulkProcessingFailureNotificationMessage(
            fn (int $failureCount): string => "{$failureCount} data masih dipakai atau punya riwayat pesanan, jadi tidak dihapus.",
        ));
    }
}
