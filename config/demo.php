<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo data
    |--------------------------------------------------------------------------
    |
    | The demo shop is seeded with a fixed random seed: every run produces the
    | same customers and orders. Only dates move, they are relative to today.
    |
    */

    'seed' => (int) env('DEMO_SEED', 20261204),

    // Shared, public password of the demo customers (shown on the demo page).
    'customer_password' => env('DEMO_CUSTOMER_PASSWORD', 'demo1234'),

    'scenarios' => database_path('data/demo/scenarios.json'),

    // Synthetic DHL tracking numbers: 12 digits with this prefix (not real).
    'tracking_prefix' => '0099',

];
