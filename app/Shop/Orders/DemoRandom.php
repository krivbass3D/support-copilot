<?php

namespace App\Shop\Orders;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Seeded randomness for reproducible demo data.
 */
class DemoRandom
{
    public readonly Randomizer $randomizer;

    public function __construct(int $seed)
    {
        $this->randomizer = new Randomizer(new Mt19937($seed));
    }

    public function int(int $min, int $max): int
    {
        return $this->randomizer->getInt($min, $max);
    }

    public function chance(float $probability): bool
    {
        return $this->randomizer->getFloat(0, 1) < $probability;
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[$this->randomizer->getInt(0, count($items) - 1)];
    }

    /**
     * @param  array<string, int|float>  $weights  value => weight
     */
    public function weighted(array $weights): string
    {
        $roll = $this->randomizer->getFloat(0, array_sum($weights));

        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return (string) $value;
            }
        }

        return (string) array_key_last($weights);
    }
}
