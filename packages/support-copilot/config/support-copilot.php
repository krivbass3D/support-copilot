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

    /*
    | Embeddings go through the Laravel AI SDK (config/ai.php holds the
    | provider keys). Without a key for the provider, indexing and search
    | fall back to keyword search (full-text + trigram) only.
    |
    | The vector column size is fixed by the migration: changing
    | "dimensions" later requires a fresh migration and re-index.
    */
    'embeddings' => [
        'enabled' => (bool) env('SUPPORT_COPILOT_EMBEDDINGS_ENABLED', true),
        'provider' => env('SUPPORT_COPILOT_EMBEDDINGS_PROVIDER', 'gemini'),
        'model' => env('SUPPORT_COPILOT_EMBEDDINGS_MODEL', 'gemini-embedding-001'),
        'dimensions' => (int) env('SUPPORT_COPILOT_EMBEDDINGS_DIMENSIONS', 768),
        // Free tier: about 100 texts/min (each text in a batch counts). 20 texts
        // every 15 s stays below that; progress is saved after each batch.
        'batch_size' => (int) env('SUPPORT_COPILOT_EMBEDDINGS_BATCH_SIZE', 20),
        'batch_delay_ms' => (int) env('SUPPORT_COPILOT_EMBEDDINGS_BATCH_DELAY_MS', 15000),
        // On 429/overload: wait retry_delay_ms × attempt (30 s, 60 s, 90 s).
        'max_retries' => 3,
        'retry_delay_ms' => 30000,
        // Provider-specific request options (Gemini task types).
        'document_options' => ['taskType' => 'RETRIEVAL_DOCUMENT'],
        'query_options' => ['taskType' => 'RETRIEVAL_QUERY'],
        // Query embeddings are cached (store from config/ai.php).
        'query_cache_seconds' => 60 * 60 * 24 * 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Knowledge indexing
    |--------------------------------------------------------------------------
    |
    | Sources are classes implementing KnowledgeSource. List them here or
    | tag them in the container with "support-copilot.sources".
    |
    */
    'indexing' => [
        'sources' => [],
        'max_chunk_chars' => 1500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Hybrid search (vector + full-text + trigram, fused with RRF)
    |--------------------------------------------------------------------------
    */
    'search' => [
        'limit' => 5,
        'candidates' => 20,
        'rrf_k' => 60,
        'trigram_threshold' => 0.4,
        // Postgres text search configuration per locale.
        'text_search_configs' => [
            'de' => 'german',
            'en' => 'english',
        ],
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
