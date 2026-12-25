<?php

namespace App\Providers;

use App\Services\Agent\LlmClient;
use App\Services\Agent\OpenAiCompatibleClient;
use App\Services\Agent\ToolRegistry;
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
        //
    }
}
