<?php

use App\Shop\Orders\OrderReferenceGenerator;
use Lunar\Models\Order;
use Random\Engine\Mt19937;
use Random\Randomizer;

it('generates references like WH-7K3M9Q without look-alike characters', function () {
    $generator = new OrderReferenceGenerator;

    foreach (range(1, 50) as $_) {
        expect($generator->generate(new Order))->toMatch(OrderReferenceGenerator::PATTERN)
            ->not->toMatch('/[01OIL]/');
    }
});

it('is reproducible with a seeded randomizer', function () {
    $generator = new OrderReferenceGenerator;

    $first = $generator->unique(new Randomizer(new Mt19937(42)));
    $second = $generator->unique(new Randomizer(new Mt19937(42)));

    expect($first)->toBe($second);
});

it('is the reference generator configured for Lunar', function () {
    expect(config('lunar.orders.reference_generator'))->toBe(OrderReferenceGenerator::class);
});
