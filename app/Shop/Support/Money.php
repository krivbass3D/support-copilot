<?php

namespace App\Shop\Support;

use Illuminate\Support\Number;
use Lunar\DataTypes\Price;

final class Money
{
    /**
     * Format cents as EUR in the current locale (de: "54,99 €", en: "€54.99").
     */
    public static function format(int $cents, ?string $locale = null): string
    {
        return (string) Number::currency($cents / 100, 'EUR', $locale ?? app()->getLocale());
    }

    /**
     * Cents of a Lunar price cast (Lunar\DataTypes\Price), an int or null.
     */
    public static function cents(mixed $price): int
    {
        return $price instanceof Price ? (int) $price->value : (int) $price;
    }
}
