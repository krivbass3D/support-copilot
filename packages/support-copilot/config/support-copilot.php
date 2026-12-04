<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HTTP routes
    |--------------------------------------------------------------------------
    */
    'routes' => [
        'enabled' => env('SUPPORT_COPILOT_ROUTES', true),
        'prefix' => 'support-copilot',
        'middleware' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Languages the assistant answers in (first = default)
    |--------------------------------------------------------------------------
    */
    'locales' => ['de', 'en'],

    /*
    |--------------------------------------------------------------------------
    | LLM and embeddings (filled in later steps)
    |--------------------------------------------------------------------------
    */
    'llm' => [
        'provider' => env('SUPPORT_COPILOT_LLM_PROVIDER', 'gemini'),
        'model' => env('SUPPORT_COPILOT_LLM_MODEL'),
        'api_key' => env('GEMINI_API_KEY'),
    ],

    'embeddings' => [
        'provider' => env('SUPPORT_COPILOT_EMBEDDINGS_PROVIDER', 'gemini'),
        'model' => env('SUPPORT_COPILOT_EMBEDDINGS_MODEL'),
        'dimensions' => (int) env('SUPPORT_COPILOT_EMBEDDINGS_DIMENSIONS', 768),
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits for the public demo
    |--------------------------------------------------------------------------
    */
    'limits' => [
        'requests_per_minute' => (int) env('SUPPORT_COPILOT_RPM', 10),
        'daily_budget_eur' => (float) env('SUPPORT_COPILOT_DAILY_BUDGET_EUR', 0),
    ],

];
