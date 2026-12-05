<?php

namespace App\Shop\Orders;

use Lunar\Base\OrderReferenceGeneratorInterface;
use Lunar\Models\Contracts\Order as OrderContract;
use Lunar\Models\Order;
use Random\Randomizer;

/**
 * Non-sequential order numbers like "WH-7K3M9Q".
 *
 * Random instead of the order ID, so numbers cannot be enumerated in the
 * guest order lookup. The alphabet skips look-alike characters (0/O, 1/I/L).
 */
class OrderReferenceGenerator implements OrderReferenceGeneratorInterface
{
    public const PREFIX = 'WH-';

    public const LENGTH = 6;

    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const PATTERN = '/^WH-[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{6}$/';

    public function generate(OrderContract $order): string
    {
        return $this->unique(new Randomizer);
    }

    /**
     * A reference not used by any order yet. Pass a seeded randomizer
     * for reproducible demo data.
     */
    public function unique(Randomizer $randomizer): string
    {
        do {
            $reference = self::PREFIX.$randomizer->getBytesFromString(self::ALPHABET, self::LENGTH);
        } while (Order::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
