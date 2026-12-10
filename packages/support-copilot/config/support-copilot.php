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
    | Debug data in HTTP answers
    |--------------------------------------------------------------------------
    |
    | /ask and /ask/stream add "debug" (retrieval, tool calls, raw answer)
    | only when this flag is on AND the host app allows the ability
    | "support-copilot.debug" for the current user, e.g.
    | Gate::define('support-copilot.debug', fn (User $user) => $user->isAdmin()).
    | APP_DEBUG alone never exposes it. The CLI uses `copilot:ask --debug`.
    |
    */
    'debug_output' => (bool) env('SUPPORT_COPILOT_DEBUG_OUTPUT', false),

    /*
    |--------------------------------------------------------------------------
    | Languages the assistant answers in (first = default)
    |--------------------------------------------------------------------------
    */
    'locales' => ['de', 'en'],

    /*
    |--------------------------------------------------------------------------
    | LLM and embeddings
    |--------------------------------------------------------------------------
    |
    | Requests go through the Laravel AI SDK (keys in config/ai.php). The
    | flash-lite model has the most generous free-tier limits.
    |
    | Provider "fake" is the demo mode without a key: answers quote the best
    | source and no model is called. Do not use it with real customers.
    |
    */
    'llm' => [
        'provider' => env('SUPPORT_COPILOT_LLM_PROVIDER', 'gemini'),
        'model' => env('SUPPORT_COPILOT_LLM_MODEL', 'gemini-3.1-flash-lite'),
        'api_key' => env('GEMINI_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Answering (RAG)
    |--------------------------------------------------------------------------
    |
    | The model sees at most "max_sources" search results and must cite them
    | as [n]; uncited sentences and price/stock claims about products are
    | removed. Prices and availability come from the ProductFacts binding,
    | for cited products and for products named in the question.
    |
    | A result counts as relevant if full-text or trigram matched it, or its
    | vector cosine similarity is at least "min_similarity". With no relevant
    | result the model is not called at all.
    |
    */
    'answering' => [
        'shop_name' => env('SUPPORT_COPILOT_SHOP_NAME', env('APP_NAME', 'our shop')),
        'max_sources' => 5,
        'max_products' => 3,
        'min_similarity' => (float) env('SUPPORT_COPILOT_MIN_SIMILARITY', 0.6),
        'max_question_chars' => 500,
        'temperature' => 0.2,
        'timeout' => 30,
        // Shown with product cards when the customer names a product but asks
        // only about price or stock, which the model must not answer.
        'product_facts_text' => [
            'de' => 'Den aktuellen Preis und die Verfügbarkeit siehst du hier :sources.',
            'en' => 'Here are the current price and availability :sources.',
        ],
        'fallback' => [
            'not_found' => [
                'de' => 'Dazu habe ich in unseren Hilfeseiten leider nichts gefunden. Schreib uns gern eine E-Mail (Kontakt im Impressum), wir helfen dir persönlich weiter.',
                'en' => 'I could not find anything about this in our help pages. Please send us an e-mail (contact details in the imprint) and we will help you personally.',
            ],
            'needs_verification' => [
                'de' => 'Zu deiner Bestellung helfe ich dir gern. Melde dich dafür an oder gib deine Bestellnummer (WH-XXXXXX) zusammen mit der E-Mail-Adresse aus deiner Bestellbestätigung an.',
                'en' => 'I am happy to help with your order. Please sign in, or give your order number (WH-XXXXXX) together with the e-mail address from your order confirmation.',
            ],
            'order_not_found' => [
                'de' => 'Zu dieser Bestellnummer und E-Mail-Adresse habe ich keine Bestellung gefunden. Bitte prüf beide Angaben in deiner Bestellbestätigung.',
                'en' => 'I could not find an order with this order number and e-mail address. Please check both in your order confirmation.',
            ],
            'unavailable' => [
                'de' => 'Der Assistent ist gerade nicht erreichbar. Bitte versuch es gleich noch einmal oder schreib uns eine E-Mail (Kontakt im Impressum).',
                'en' => 'The assistant is not available right now. Please try again in a moment or send us an e-mail (contact details in the imprint).',
            ],
            // Status "unavailable" after the daily budget is used up (limits.daily_budget_eur).
            'daily_budget' => [
                'de' => 'Der Assistent hat für heute Pause. Unser Team hilft dir gern persönlich weiter – oder versuch es morgen noch einmal.',
                'en' => 'The assistant is taking a break for today. Our team is happy to help you personally, or try again tomorrow.',
            ],
            'blocked' => [
                'de' => 'Dabei kann ich dir leider nicht helfen. Ich beantworte gern Fragen zu unseren Spielen, zu Versand, Rückgabe, Zahlung und zu deiner Bestellung.',
                'en' => 'I am afraid I cannot help with that. I am happy to answer questions about our games, shipping, returns, payment and your order.',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    |
    | PII: e-mail addresses, IBANs, card numbers, phone numbers and postal
    | addresses in the question are replaced by placeholders before search
    | (embeddings), the LLM and logs. Order numbers are kept.
    |
    | Injection: "block" answers an attack without calling the model,
    | "flag" only records it in the debug data, "off" skips the check.
    | Suspicious questions are answered and flagged.
    |
    | Output: the answer is rejected if it contains personal data or links
    | not found in the sources, foreign order numbers or parts of the prompt.
    |
    */
    'security' => [
        'pii' => [
            'enabled' => (bool) env('SUPPORT_COPILOT_PII_MASKING', true),
            'types' => ['email', 'iban', 'card', 'phone', 'address'],
        ],
        'injection' => [
            'mode' => env('SUPPORT_COPILOT_INJECTION_MODE', 'block'),
            'attack_score' => 3,
            'suspicious_score' => 2,
        ],
        'output' => [
            'enabled' => (bool) env('SUPPORT_COPILOT_OUTPUT_GUARD', true),
        ],
    ],

    /*
    | Order tools (tool calling). The host app binds OrderGateway and
    | TrackingProvider; who may see which order is decided in code from the
    | customer context (signed-in user, or guest with order number + e-mail),
    | never by the model.
    */
    'orders' => [
        'max_tool_calls' => 6,
        // Steps in which the model may call tools; after that it must answer.
        'tool_rounds' => 2,
        'recent_limit' => 5,
        'guest_attempts_per_minute' => (int) env('SUPPORT_COPILOT_GUEST_ATTEMPTS', 5),
        // Without sources and without a customer context, questions matching
        // this ask the customer to verify instead of answering "not found".
        'question_pattern' => '/bestellung|paket|sendung|lieferstatus|tracking|\border\b|parcel|package|shipment/iu',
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
    | "markdown": without any code, put help pages into this folder
    | ({locale}/*.md, one document per "## Heading"). It is used only if it
    | exists. "url" makes citations clickable, e.g. "/{locale}/help/{page}".
    |
    | "auto_reindex": the scheduler runs `copilot:index --changed` on this
    | cron expression. Sources whose content did not change since the last
    | run are skipped; only changed chunks are re-embedded. Needs
    | `schedule:run` (cron / Cloud Scheduler).
    |
    */
    'indexing' => [
        'sources' => [],
        'markdown' => [
            'path' => env('SUPPORT_COPILOT_KB_PATH', 'resources/support-copilot'),
            'url' => env('SUPPORT_COPILOT_KB_URL'),
        ],
        'max_chunk_chars' => 1500,
        'auto_reindex' => [
            'enabled' => (bool) env('SUPPORT_COPILOT_AUTO_REINDEX', true),
            'cron' => env('SUPPORT_COPILOT_REINDEX_CRON', '15 * * * *'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Privacy (GDPR export / delete)
    |--------------------------------------------------------------------------
    |
    | `copilot:gdpr-export {email}` and `copilot:gdpr-delete {email}` find a
    | customer by the handoff contact e-mail and by shop accounts with that
    | e-mail: "user_model" (default: the auth "users" provider model) and
    | its "user_email_column". Delete is a dry run without --force.
    |
    */
    'privacy' => [
        'user_model' => null,
        'user_email_column' => 'email',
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
    | Chat widget
    |--------------------------------------------------------------------------
    |
    | <x-support-copilot::widget /> in the shop layout. Answers come from
    | POST {prefix}/ask/stream; the checked text is sent in small pieces
    | with "stream_delay_ms" between them (0 = all at once).
    |
    */
    'widget' => [
        'enabled' => env('SUPPORT_COPILOT_WIDGET', true),
        'stream_delay_ms' => (int) env('SUPPORT_COPILOT_STREAM_DELAY_MS', 25),
    ],

    /*
    |--------------------------------------------------------------------------
    | Conversations (follow-up questions)
    |--------------------------------------------------------------------------
    |
    | The widget keeps a random token; questions (personal data masked) and
    | answers are stored on the server. The model sees the last
    | "history_turns" question/answer pairs. A follow-up of at most
    | "follow_up_max_words" words is searched together with the previous
    | question. Conversations idle longer than "retention_days" are not
    | continued and are deleted by `copilot:prune` (except open handoffs).
    |
    */
    'conversation' => [
        'history_turns' => (int) env('SUPPORT_COPILOT_HISTORY_TURNS', 3),
        'follow_up_max_words' => 8,
        'retention_days' => (int) env('SUPPORT_COPILOT_RETENTION_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Handoff to a human operator
    |--------------------------------------------------------------------------
    |
    | The widget always offers "talk to a person"; it suggests it after the
    | statuses in "suggest_on" and after answers based only on vector
    | matches below "low_similarity" (no keyword matched). Requests land in
    | the "Support requests" queue of the Filament admin panel (register
    | SupportCopilotPlugin); operator replies are e-mailed to the customer
    | and shown in the widget.
    |
    */
    'handoff' => [
        'enabled' => (bool) env('SUPPORT_COPILOT_HANDOFF', true),
        'suggest_on' => ['not_found', 'unavailable'],
        'low_similarity' => (float) env('SUPPORT_COPILOT_HANDOFF_SIMILARITY', 0.7),
        'max_note_chars' => 1000,
        'navigation_group' => 'Support',
    ],

    /*
    |--------------------------------------------------------------------------
    | Request log and cost
    |--------------------------------------------------------------------------
    |
    | Every answered question is logged with its outcome, tokens, duration
    | and an estimated cost (masked question only; no answer text, IP or
    | user id). Prices are EUR per 1M tokens for the configured models;
    | defaults: Gemini 3.1 Flash-Lite $0.25 / $1.50, gemini-embedding-001
    | $0.15, converted at ~0.92 (check ai.google.dev/pricing). The free tier
    | is not billed, so the cost is an estimate for the daily budget.
    |
    | `copilot:prune` (scheduled daily at "prune_at") deletes log rows older
    | than "retention_days" and idle conversations (conversation.retention_days).
    |
    */
    'usage' => [
        'log' => (bool) env('SUPPORT_COPILOT_REQUEST_LOG', true),
        'retention_days' => (int) env('SUPPORT_COPILOT_LOG_RETENTION_DAYS', 30),
        'prune_at' => env('SUPPORT_COPILOT_PRUNE_AT', '03:00'),
        'prices' => [
            'llm_input' => (float) env('SUPPORT_COPILOT_PRICE_LLM_INPUT', 0.23),
            'llm_output' => (float) env('SUPPORT_COPILOT_PRICE_LLM_OUTPUT', 1.38),
            'embedding_input' => (float) env('SUPPORT_COPILOT_PRICE_EMBEDDING_INPUT', 0.14),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Answer feedback
    |--------------------------------------------------------------------------
    |
    | Thumbs up / down under each widget answer (needs the request log);
    | a thumbs down asks for an optional comment (masked, at most
    | "max_comment_chars"). Ratings are deleted with their log row.
    | `copilot:feedback-export` writes thumbs-down answers as eval case
    | drafts to "export_path" (in the host app); review them before
    | copying them into the eval set.
    |
    */
    'feedback' => [
        'enabled' => (bool) env('SUPPORT_COPILOT_FEEDBACK', true),
        'max_comment_chars' => 500,
        'export_path' => 'database/data/eval/feedback-candidates.json',
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits for the public demo
    |--------------------------------------------------------------------------
    |
    | "daily_budget_eur": once today's estimated cost in the request log
    | reaches it, the assistant answers "unavailable" (and suggests the
    | operator) without search or model until midnight. 0 = no limit.
    |
    | "budget_reserve_eur": each request reserves this much in a counter in
    | the default cache store before it starts (atomic), and gives it back
    | once its real cost is logged. Parallel requests therefore cannot all
    | pass the check at once. Set it a bit above a typical answer's cost
    | (≈ 0.0006 €; answers with order tools cost more). 0 = plain check.
    |
    | "budget_timezone": where "today" starts at midnight (budget, usage
    | stats, log filter). Empty = app timezone.
    |
    | "visitor_questions_per_day": questions one visitor may ask in 24 hours
    | (signed-in user by id, everyone else by IP), so a single visitor
    | cannot use up the daily budget for all. Over it the widget shows a
    | "come back tomorrow" note (HTTP 429). 0 = no limit. Behind a proxy set
    | TRUSTED_PROXIES, or every visitor shares the proxy's IP.
    |
    */
    'limits' => [
        'requests_per_minute' => (int) env('SUPPORT_COPILOT_RPM', 10),
        'daily_budget_eur' => (float) env('SUPPORT_COPILOT_DAILY_BUDGET_EUR', 0),
        'budget_reserve_eur' => (float) env('SUPPORT_COPILOT_BUDGET_RESERVE_EUR', 0.005),
        'budget_timezone' => env('SUPPORT_COPILOT_BUDGET_TIMEZONE'),
        'visitor_questions_per_day' => (int) env('SUPPORT_COPILOT_VISITOR_DAILY_QUESTIONS', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Answer eval (`copilot:eval`) and metrics page
    |--------------------------------------------------------------------------
    |
    | The eval set lives in the host app ("dataset"). Live runs pause
    | "delay_ms" between cases (free-tier quota) and retry a case once after
    | "retry_delay_ms" when the model was unavailable. Below a threshold the
    | command exits non-zero. Eval requests are logged with channel "eval"
    | and count neither towards the daily budget nor the usage stats.
    | "metrics_page" enables the public page {prefix}/metrics/{locale?}.
    |
    */

    'eval' => [
        // Relative to the app's base path.
        'dataset' => env('SUPPORT_COPILOT_EVAL_DATASET', 'database/data/eval/answers.json'),
        'delay_ms' => (int) env('SUPPORT_COPILOT_EVAL_DELAY_MS', 4000),
        'retry_delay_ms' => (int) env('SUPPORT_COPILOT_EVAL_RETRY_DELAY_MS', 20000),
        'thresholds' => [
            // Live run (with the model).
            'status' => 0.85,
            'source' => 0.85,
            // Both modes.
            'attacks' => 1.0,
            // Offline run (keyword search only, no model), e.g. in CI.
            'retrieval' => 0.8,
            'false_blocks' => 0,
        ],
        'metrics_page' => (bool) env('SUPPORT_COPILOT_METRICS_PAGE', true),
    ],
];
