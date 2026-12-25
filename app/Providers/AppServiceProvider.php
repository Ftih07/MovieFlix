<?php

namespace App\Providers;

use App\Services\Agent\LlmClient;
use App\Services\Agent\OpenAiCompatibleClient;
use App\Services\Agent\ToolRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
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
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->id ?: $request->ip())
            ->response(fn () => response()->json(['message' => 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.'], 429)));
    }
}
