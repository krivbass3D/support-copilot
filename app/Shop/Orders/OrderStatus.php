<?php

namespace App\Shop\Orders;

/**
 * Customer-facing labels of the order statuses (wording as in faq#status-bedeutung).
 */
final class OrderStatus
{
    private const LABELS = [
        'awaiting-payment' => 'Payment pending',
        'processing' => 'Processing',
        'partially-dispatched' => 'Partially shipped',
        'dispatched' => 'Shipped',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'returned' => 'Return received',
    ];

    private const COLORS = [
        'awaiting-payment' => 'amber',
        'processing' => 'sky',
        'partially-dispatched' => 'indigo',
        'dispatched' => 'indigo',
        'delivered' => 'emerald',
        'cancelled' => 'stone',
        'returned' => 'stone',
    ];

    public static function label(string $status): string
    {
        return __(self::LABELS[$status] ?? $status);
    }

    /**
     * Tailwind colour name for the status badge.
     */
    public static function color(string $status): string
    {
        return self::COLORS[$status] ?? 'stone';
    }
}
