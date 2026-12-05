<?php

namespace App\Shop\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Lunar\Models\Language;
use Lunar\Models\Url;

/**
 * Locale-prefixed storefront URLs (/de/..., /en/...) with translated path
 * segments, and per-language slugs of Lunar elements (products, categories).
 */
final class LocalizedUrl
{
    /**
     * Translated path segments: key => [locale => segment].
     */
    public const SEGMENTS = [
        'category' => ['de' => 'kategorie', 'en' => 'category'],
        'product' => ['de' => 'produkt', 'en' => 'product'],
        'search' => ['de' => 'suche', 'en' => 'search'],
        'login' => ['de' => 'anmelden', 'en' => 'login'],
        'logout' => ['de' => 'abmelden', 'en' => 'logout'],
        'account' => ['de' => 'konto', 'en' => 'account'],
        'orders' => ['de' => 'bestellungen', 'en' => 'orders'],
        'order-status' => ['de' => 'bestellstatus', 'en' => 'order-status'],
    ];

    /** @var array<string, int>|null language code => id */
    private static ?array $languageIds = null;

    /**
     * @return list<string>
     */
    public static function locales(): array
    {
        /** @var list<string> */
        return config('shop.locales');
    }

    public static function defaultLocale(): string
    {
        return self::locales()[0];
    }

    /**
     * Locale of a storefront request from its route name ("en.account" => "en").
     * Works before SetLocale ran, e.g. in the auth middleware.
     */
    public static function fromRequest(Request $request): string
    {
        $prefix = strstr((string) $request->route()?->getName(), '.', true);

        return self::isSupported($prefix ?: null) ? (string) $prefix : self::defaultLocale();
    }

    public static function isSupported(?string $locale): bool
    {
        return in_array($locale, self::locales(), true);
    }

    public static function segment(string $key, string $locale): string
    {
        return self::SEGMENTS[$key][$locale];
    }

    /**
     * URL of a named storefront route ("product" => route "de.product").
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = [], ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return route("{$locale}.{$name}", $parameters);
    }

    /**
     * Same route in every locale (pages without translated slugs).
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, string>
     */
    public static function alternates(string $name, array $parameters = []): array
    {
        $urls = [];
        foreach (self::locales() as $locale) {
            $urls[$locale] = self::route($name, $parameters, $locale);
        }

        return $urls;
    }

    /**
     * Slug of a Lunar element (product, collection) in a language.
     * Expects the "urls" relation to be loaded.
     */
    public static function slug(Model $element, string $locale): ?string
    {
        $languageId = self::languageId($locale);

        /** @var iterable<Url> $urls */
        $urls = $element->getRelationValue('urls') ?? [];

        foreach ($urls as $url) {
            if ((int) $url->language_id === $languageId) {
                return (string) $url->slug;
            }
        }

        return null;
    }

    public static function languageId(string $locale): int
    {
        self::$languageIds ??= Language::query()->pluck('id', 'code')->map(fn ($id) => (int) $id)->all();

        return self::$languageIds[$locale] ?? 0;
    }

    /**
     * Forget cached language ids (tests re-seed the database).
     */
    public static function flush(): void
    {
        self::$languageIds = null;
    }
}
