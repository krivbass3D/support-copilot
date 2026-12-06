<?php

use App\Shop\Support\LocalizedUrl;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Storefront login and account pages in the language of the requested page
        // (the auth middleware runs before SetLocale).
        $middleware->redirectGuestsTo(fn (Request $request) => LocalizedUrl::route('login', locale: LocalizedUrl::fromRequest($request)));
        $middleware->redirectUsersTo(fn (Request $request) => LocalizedUrl::route('account', locale: LocalizedUrl::fromRequest($request)));

        // Behind a TLS-terminating proxy (GitHub Codespaces, Cloud Run) set
        // TRUSTED_PROXIES=* (or a comma-separated list) so generated URLs use https.
        $proxies = (string) env('TRUSTED_PROXIES', '');

        if ($proxies !== '') {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
