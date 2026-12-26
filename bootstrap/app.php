<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\PreviousPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // MIDTRANS WEBHOOK
        $middleware->validateCsrfTokens(except: [
            'midtrans/webhook',
        ]);

        $middleware->redirectUsersTo('/');

        // Tandai pengalihan ini supaya tujuannya tidak diganti halaman asal
        $middleware->redirectGuestsTo(function (Request $request) {
            $request->session()->flash(PreviousPage::LOGIN_REQUIRED, true);

            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
