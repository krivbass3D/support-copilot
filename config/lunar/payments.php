<?php

return [

    'default' => env('PAYMENTS_TYPE', 'cash-in-hand'),

    'types' => [
        'cash-in-hand' => [
            'driver' => 'offline',
            'authorized' => 'payment-offline',
        ],

        // Demo payment methods: simulated, no real payment provider.
        'paypal' => ['driver' => 'offline', 'authorized' => 'processing'],
        'card' => ['driver' => 'offline', 'authorized' => 'processing'],
        'invoice' => ['driver' => 'offline', 'authorized' => 'processing'],
        'prepayment' => ['driver' => 'offline', 'authorized' => 'awaiting-payment'],
    ],

];
