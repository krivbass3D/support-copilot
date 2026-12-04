<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo shop
    |--------------------------------------------------------------------------
    |
    | Würfelhafen is a fictional board game shop used to demonstrate the
    | support assistant. No real company, products or orders.
    |
    */

    'name' => env('SHOP_NAME', 'Würfelhafen'),

    'locales' => ['de', 'en'],

    /*
    |--------------------------------------------------------------------------
    | Help pages (FAQ and policies)
    |--------------------------------------------------------------------------
    |
    | Markdown sources live in resources/content/help/{locale}/{key}.md.
    | Every section heading carries an explicit, language-independent anchor
    | ({#anchor}), so source links survive language switches and wording edits.
    |
    */

    'help' => [
        'path' => resource_path('content/help'),

        'url_prefix' => ['de' => 'hilfe', 'en' => 'help'],

        // key => URL slug per locale (order = navigation order)
        'pages' => [
            'versand' => ['de' => 'versand', 'en' => 'shipping'],
            'rueckgabe' => ['de' => 'rueckgabe', 'en' => 'returns'],
            'zahlung' => ['de' => 'zahlung', 'en' => 'payment'],
            'garantie' => ['de' => 'garantie', 'en' => 'warranty'],
            'spieleberatung' => ['de' => 'spieleberatung', 'en' => 'game-advice'],
            'faq' => ['de' => 'faq', 'en' => 'faq'],
            'impressum' => ['de' => 'impressum', 'en' => 'legal-notice'],
            'datenschutz' => ['de' => 'datenschutz', 'en' => 'privacy'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Legal notice override
    |--------------------------------------------------------------------------
    |
    | Empty by default: the fictional data from impressum.md is shown. Set
    | these in .env (never in the repository) if a real legal notice is
    | needed for the public demo. Used by the storefront (step 2d).
    |
    */

    'legal' => [
        'name' => env('SHOP_LEGAL_NAME'),
        'address' => env('SHOP_LEGAL_ADDRESS'),
        'email' => env('SHOP_LEGAL_EMAIL'),
    ],

];
