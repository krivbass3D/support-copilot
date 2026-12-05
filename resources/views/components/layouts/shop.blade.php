@props([
    'title' => null,
    'description' => null,
    'alternates' => [],
    'noindex' => false,
    'jsonLd' => [],
])
@php
    use App\Shop\Support\LocalizedUrl;

    $locale = app()->getLocale();
    $shopName = config('shop.name');
    $pageTitle = $title ? $title.' – '.$shopName : $shopName.' – '.__('Board games, card games and puzzle books');
    $canonical = $alternates[$locale] ?? url()->current();
    $languageNames = ['de' => 'Deutsch', 'en' => 'English'];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    @if ($description)
        <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($description), 160) }}">
    @endif
    @if ($noindex)
        <meta name="robots" content="noindex, follow">
    @else
        <link rel="canonical" href="{{ $canonical }}">
        @foreach ($alternates as $altLocale => $altUrl)
            <link rel="alternate" hreflang="{{ $altLocale }}" href="{{ $altUrl }}">
        @endforeach
        @isset($alternates[LocalizedUrl::defaultLocale()])
            <link rel="alternate" hreflang="x-default" href="{{ $alternates[LocalizedUrl::defaultLocale()] }}">
        @endisset
    @endif
    <meta property="og:site_name" content="{{ $shopName }}">
    <meta property="og:title" content="{{ $title ?? $shopName }}">
    <meta property="og:locale" content="{{ $locale === 'de' ? 'de_DE' : 'en_GB' }}">
    @foreach ($jsonLd as $schema)
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endforeach
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-stone-50 text-stone-800 antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

    {{-- Demo notice: no real shop, no real orders. --}}
    <div class="bg-amber-300 px-4 py-1.5 text-center text-sm font-medium text-amber-950" role="note">
        {{ __('Demo shop – no real orders. All products, customers and orders are fictional.') }}
        <a href="{{ LocalizedUrl::route('help.show', ['slug' => config('shop.help.pages.impressum.'.$locale)]) }}#demo-hinweis" class="underline underline-offset-2">{{ __('Learn more') }}</a>
    </div>

    <header class="border-b border-stone-200 bg-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-3 px-4 py-4">
            <a href="{{ LocalizedUrl::route('home') }}" class="flex items-center gap-2 text-xl font-bold tracking-tight text-teal-800">
                <svg viewBox="0 0 32 32" class="size-8" aria-hidden="true"><rect x="3" y="3" width="26" height="26" rx="6" fill="currentColor"/><g fill="#fff"><circle cx="10" cy="10" r="2.5"/><circle cx="16" cy="16" r="2.5"/><circle cx="22" cy="22" r="2.5"/></g></svg>
                {{ $shopName }}
            </a>

            <form action="{{ LocalizedUrl::route('search') }}" method="get" role="search" class="order-last w-full sm:order-none sm:w-auto sm:flex-1">
                <label for="site-search" class="sr-only">{{ __('Search') }}</label>
                <input id="site-search" type="search" name="q" value="{{ request()->routeIs($locale.'.search') ? request('q') : '' }}"
                       placeholder="{{ __('Search games, brands, item numbers…') }}" maxlength="100"
                       class="w-full rounded-lg border border-stone-300 bg-stone-50 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20">
            </form>

            <nav class="ml-auto flex items-center gap-4 text-sm" aria-label="{{ __('Service') }}">
                <a href="{{ LocalizedUrl::route('order-status') }}" class="hover:text-teal-700">{{ __('Order status') }}</a>
                @auth
                    <a href="{{ LocalizedUrl::route('account') }}" class="hover:text-teal-700">{{ __('My account') }}</a>
                @else
                    <a href="{{ LocalizedUrl::route('login') }}" class="hover:text-teal-700">{{ __('Log in') }}</a>
                @endauth
                <div class="flex gap-1" aria-label="{{ __('Language') }}">
                    @foreach ($locales as $altLocale)
                        @if ($altLocale === $locale)
                            <span class="rounded bg-teal-700 px-1.5 py-0.5 text-xs font-semibold uppercase text-white" aria-current="true" title="{{ $languageNames[$altLocale] ?? $altLocale }}">{{ $altLocale }}</span>
                        @else
                            <a href="{{ $alternates[$altLocale] ?? LocalizedUrl::route('home', locale: $altLocale) }}" hreflang="{{ $altLocale }}" lang="{{ $altLocale }}"
                               class="rounded px-1.5 py-0.5 text-xs font-semibold uppercase text-stone-500 hover:bg-stone-100" title="{{ $languageNames[$altLocale] ?? $altLocale }}">{{ $altLocale }}</a>
                        @endif
                    @endforeach
                </div>
            </nav>
        </div>

        <nav class="border-t border-stone-100" aria-label="{{ __('Categories') }}">
            <ul class="mx-auto flex max-w-6xl gap-5 overflow-x-auto px-4 py-2 text-sm font-medium">
                @foreach ($navCategories as $navCategory)
                    @php($navSlug = LocalizedUrl::slug($navCategory, $locale))
                    @if ($navSlug)
                        <li class="shrink-0">
                            <a href="{{ LocalizedUrl::route('category', ['slug' => $navSlug]) }}" class="text-stone-600 hover:text-teal-700">{{ $navCategory->translateAttribute('name') }}</a>
                        </li>
                    @endif
                @endforeach
                <li class="shrink-0"><a href="{{ LocalizedUrl::route('help.index') }}" class="text-stone-600 hover:text-teal-700">{{ __('Help') }}</a></li>
            </ul>
        </nav>
    </header>

    <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
        {{ $slot }}
    </main>

    <footer class="border-t border-stone-200 bg-white text-sm text-stone-600">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:grid-cols-3">
            <div>
                <p class="font-semibold text-stone-800">{{ $shopName }}</p>
                <p class="mt-2">{{ __('A fictional board game shop for a portfolio project: an AI support assistant for Laravel shops.') }}</p>
            </div>
            <div>
                <p class="font-semibold text-stone-800">{{ __('Help & service') }}</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($helpPages as $helpPage)
                        @continue(in_array($helpPage->key, ['impressum', 'datenschutz'], true))
                        <li><a href="{{ url($helpPage->path) }}" class="hover:text-teal-700">{{ $helpPage->title }}</a></li>
                    @endforeach
                    <li><a href="{{ LocalizedUrl::route('order-status') }}" class="hover:text-teal-700">{{ __('Order status') }}</a></li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-stone-800">{{ __('Legal') }}</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($helpPages as $helpPage)
                        @continue(! in_array($helpPage->key, ['impressum', 'datenschutz'], true))
                        <li><a href="{{ url($helpPage->path) }}" class="hover:text-teal-700">{{ $helpPage->title }}</a></li>
                    @endforeach
                </ul>
                <p class="mt-4 text-xs text-stone-500">{{ __('All prices include VAT, plus shipping.') }}</p>
            </div>
        </div>
    </footer>

    {{-- Support chat widget (package support-copilot). --}}
    @php($privacyPage = collect($helpPages)->firstWhere('key', 'datenschutz'))
    <x-support-copilot::widget
        :locale="$locale"
        :privacy-url="$privacyPage ? url($privacyPage->path) : null"
        :login-url="LocalizedUrl::route('login')"
    />
    @stack('scripts')
</body>
</html>
