<?php

namespace App\Http\Middleware;

use App\Shop\Support\LocalizedUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the application locale from the route group (/de/..., /en/...).
 */
class SetLocale
{
    public function handle(Request $request, Closure $next, ?string $locale = null): Response
    {
        $locale = LocalizedUrl::isSupported($locale) ? (string) $locale : LocalizedUrl::defaultLocale();

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
