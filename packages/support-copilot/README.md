# Support-Copilot for Laravel shops

[![Packagist](https://img.shields.io/packagist/v/krivbass3d/support-copilot)](https://packagist.org/packages/krivbass3d/support-copilot)
[![Tests](https://github.com/krivbass3d/support-copilot/actions/workflows/package.yml/badge.svg)](https://github.com/krivbass3d/support-copilot/actions/workflows/package.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

AI support assistant for Laravel shops: answers with sources, order status and tracking for the customer's own orders, prompt-injection and PII protection, human handoff, an eval command and request/cost logging.

![Chat widget: a cited answer, a guest order check and a blocked prompt injection](https://raw.githubusercontent.com/krivbass3d/support-copilot/main/docs/images/widget-en.gif)

**[Live demo](https://support-copilot-9843100504.europe-west3.run.app)** · [Interactive walkthrough](https://krivbass3d.github.io/support-copilot/walkthrough/) · [Changelog](CHANGELOG.md)

> This repository is a read-only split of `packages/support-copilot` from the [support-copilot](https://github.com/krivbass3d/support-copilot) monorepo, which also holds the demo shop. Please open issues and pull requests there.

## How it works

```mermaid
flowchart LR
    Q["Question"] --> M["Mask PII"] --> D{"Injection?"}
    D -- attack --> B["Blocked<br/>(no model call)"]
    D -- ok --> BU{"Daily budget<br/>left?"}
    BU -- no --> U["Unavailable +<br/>offer a human"]
    BU -- yes --> S["Hybrid search<br/>vector + FTS + trigram"]
    S -- nothing relevant --> NF["Not found /<br/>verify order"]
    S --> L["LLM<br/>+ order tools"]
    L --> G["Citation and<br/>output guards"]
    G -- fail --> B
    G -- ok --> A["Streamed answer<br/>with sources"]
```

## Design decisions

| Decision | Why | Trade-off |
|---|---|---|
| Answer with sources or not at all; prices and stock are read live | A confident wrong answer is worse than "I don't know" | Answers are shorter |
| Orders only through tool calls, ownership checked in PHP | Authorization must not depend on the model obeying a prompt | Guests have to verify |
| Hybrid search: pgvector + full-text + trigram, merged with RRF | Handles German compounds and typos, works without an API key | PostgreSQL only |
| PII masking and injection heuristics before the model, guards after it | Deterministic, testable, no extra quota | Creative role-play can slip past the first layer |
| Only checked text is streamed | Raw tokens could show what a guard would remove | First word arrives after full generation |
| Fixed eval set with rule-based scoring, no LLM judge | Cheap and reproducible | Answer style is not measured |

Full reasoning: [DECISIONS.md](https://github.com/krivbass3d/support-copilot/blob/main/docs/DECISIONS.md) · [ARCHITECTURE.md](https://github.com/krivbass3d/support-copilot/blob/main/docs/ARCHITECTURE.md) · [GDPR note](https://github.com/krivbass3d/support-copilot/blob/main/docs/GDPR.md) · [eval results](https://github.com/krivbass3d/support-copilot/blob/main/docs/EVAL.md)

## Requirements

- PHP 8.3+, Laravel 12 or 13
- PostgreSQL with the `vector` (pgvector) and `pg_trgm` extensions (migrations enable them)
- [Laravel AI SDK](https://laravel.com/docs/ai-sdk) (`laravel/ai`, installed as a dependency), configured with a provider key, e.g. `GEMINI_API_KEY`
- Optional: Filament 4 for the handoff queue and the request log

## Installation

```bash
composer require krivbass3d/support-copilot
php artisan copilot:install
```

`copilot:install` checks that Postgres offers `vector` and `pg_trgm`, publishes the config, adds `GEMINI_API_KEY` to `.env`, runs the migrations and sets up the operator panel: your existing Filament panel, a separate one at `/support-admin`, or none. It never overwrites existing files or values, so it is safe to run again. Without questions: `--admin=existing|standalone|none --demo --no-migrate --no-interaction`.

**Demo mode without an API key:** `SUPPORT_COPILOT_LLM_PROVIDER=fake` (offered by the installer). Search is keyword-only and the answer quotes the best source; no model is called. Do not use it with real customers.

## Help pages without code

Put Markdown files into `resources/support-copilot/{locale}/` (e.g. `de/versand.md`), then run `php artisan copilot:index`. Every `## Heading` becomes one citable section; `## Heading {#anchor}` sets the anchor. Set `SUPPORT_COPILOT_KB_URL=/{locale}/help/{page}` to make citations clickable, `SUPPORT_COPILOT_KB_PATH` for another folder.

The scheduler runs `copilot:index --changed` hourly (`SUPPORT_COPILOT_REINDEX_CRON`, off with `SUPPORT_COPILOT_AUTO_REINDEX=false`): sources whose content did not change are skipped, only changed chunks are re-embedded. Needs `schedule:run`.

## Privacy (GDPR)

```bash
php artisan copilot:gdpr-export max@example.com      # JSON to storage/app/support-copilot/
php artisan copilot:gdpr-delete max@example.com      # dry run: only counts
php artisan copilot:gdpr-delete max@example.com --force   # asks, then deletes in one transaction
```

A customer is found by the handoff contact e-mail (stored encrypted plus a keyed hash) and by shop accounts with that e-mail (`privacy.user_model`, default the auth `users` model; add ids with `--user=`). Covered: conversations, messages, handoffs, request log rows of those conversations and their feedback. Request log rows without a conversation (CLI) cannot be linked to a person. With `--no-interaction`, `--force` deletes without asking.

## Events

| Event | When | Payload |
|---|---|---|
| `Events\AnswerGiven` | a customer got an answer (not for eval runs) | `answer`, masked `question`, `channel`, `conversationId` |
| `Events\HandoffCreated` | a conversation entered the operator queue | `conversation` |
| `Events\BudgetExceeded` | first question refused over the daily budget, once a day | `limitEur` |
| `Events\KnowledgeReindexed` | an indexing run created, updated or deleted chunks | `report` |
| `Events\CustomerDataErased` | `copilot:gdpr-delete --force` deleted a customer's data | `emailHash`, `userIds`, `counts` |

A listener that throws is reported and does not break the answer. Queue slow listeners (`ShouldQueue`).

## Connect your shop

For order questions start with a skeleton: `php artisan copilot:make-order-gateway`.

The package knows nothing about your shop. Bind these interfaces in a service provider:

```php
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;

public function register(): void
{
    // What the assistant may cite: help pages, products, …
    $this->app->tag([HelpPagesSource::class, ProductsSource::class], SourceRegistry::TAG);

    // Live price and availability (never generated by the model).
    $this->app->bind(ProductFacts::class, MyProductFacts::class);

    // Orders of a customer and guest verification (order number + e-mail).
    $this->app->bind(OrderGateway::class, MyOrderGateway::class);
    $this->app->bind(TrackingProvider::class, MyCarrierTracking::class);
}
```

| Interface | Methods |
|---|---|
| `Knowledge\KnowledgeSource` | `name()`, `documents(string $locale): iterable<Document>`; each `Document` has a key, title, content, a citable URL (with `#anchor`) and keywords |
| `Answering\ProductFacts` | `forProducts(array $productIds, string $locale)` → price, availability, URL |
| `Orders\OrderGateway` | `normalizeReference`, `referencesIn`, `verifyGuest`, `find`, `recent`; `find`/`recent` receive a `CustomerContext` and must return only that customer's orders |
| `Orders\TrackingProvider` | `events(ShipmentSummary $shipment)` |

Without order bindings the assistant answers knowledge questions only. The demo shop's implementations are in [`app/Shop`](https://github.com/krivbass3d/support-copilot/tree/main/app/Shop).

Then build the index:

```bash
php artisan copilot:index
php artisan copilot:doctor
```

## Widget

Add the Blade component to your layout:

```blade
<x-support-copilot::widget :locale="app()->getLocale()" :privacy-url="url('/datenschutz')" :login-url="route('login')" />
```

It loads `/support-copilot/widget.js` (no build step) and talks to `/support-copilot/ask/stream` via Server-Sent Events.

Pages that are not Blade views (a static page, another frontend on the same domain) can embed it with one line; the widget then loads its config from `/support-copilot/widget/config`:

```html
<script src="/support-copilot/widget.js" data-locale="de" data-privacy-url="/datenschutz" data-login-url="/login" defer></script>
```

The widget source is TypeScript in `resources/js`; the built `resources/dist/widget.js` ships with the package, so you need no Node. To change it: `npm ci && npm run build` (type check + Vite), browser tests: `npx playwright test`.

## Admin panel (Filament)

```php
$panel->plugin(\Krivbass3d\SupportCopilot\Filament\SupportCopilotPlugin::make());
```

Adds the *Support-Anfragen* handoff queue, the *Assistent-Log* and a usage widget.

In a request of the queue, *Antwort mit Entwurf* (reply with draft) lets the copilot prepare the answer: a short summary of the conversation, the customer's own orders (signed-in user or verified guest order, the same rule as in the chat), help sources for the open question and a reply draft whose sentences cite them ([1], [O1]). The operator edits it and sends it like any reply, without the markers. Drafts count towards the daily budget and appear in the log with channel `operator`, not in the quality stats.

## Endpoints

| Route | Purpose |
|---|---|
| `POST /support-copilot/ask` | Answer as JSON |
| `POST /support-copilot/ask/stream` | Answer as Server-Sent Events (stages, checked text, result) |
| `POST /support-copilot/handoff` | Hand the conversation over to a human |
| `POST /support-copilot/conversation` | Handoff status and operator replies |
| `GET /support-copilot/metrics/{locale?}` | Public quality page |
| `GET /support-copilot/health` | Health check |

All POST routes are rate-limited (`SUPPORT_COPILOT_RPM`, default 10/min per IP).

## Configuration

See [`config/support-copilot.php`](config/support-copilot.php); every option is documented there. The most important environment variables:

| Variable | Default | Purpose |
|---|---|---|
| `SUPPORT_COPILOT_LLM_MODEL` | `gemini-3.1-flash-lite` | Answer model |
| `SUPPORT_COPILOT_DAILY_BUDGET_EUR` | `0` (off) | Stop answering once today's estimated cost is reached |
| `SUPPORT_COPILOT_VISITOR_DAILY_QUESTIONS` | `0` (off) | Questions per visitor (user id or IP) in 24 h, so one visitor cannot use up the daily budget |
| `SUPPORT_COPILOT_RETENTION_DAYS` | `30` | Conversation retention |
| `SUPPORT_COPILOT_LOG_RETENTION_DAYS` | `30` | Request-log retention |
| `SUPPORT_COPILOT_WIDGET` | `true` | Widget on/off |
| `SUPPORT_COPILOT_METRICS_PAGE` | `true` | Public metrics page on/off |

## Commands

| Command | Purpose |
|---|---|
| `copilot:install` | Set up the package |
| `copilot:doctor` | Check the environment |
| `copilot:index` (`--changed`) | Build or refresh the search index |
| `copilot:search`, `copilot:ask` | Try retrieval and answers from the console |
| `copilot:eval` (`--offline`) | Run the eval set |
| `copilot:feedback-export` | Turn rated answers into eval drafts |
| `copilot:make-order-gateway` | Generate an order gateway skeleton |
| `copilot:gdpr-export`, `copilot:gdpr-delete` | Customer data export and deletion |
| `copilot:prune` | Delete data past retention |

## Versioning

[Semantic Versioning](https://semver.org). The public API is the interfaces and events listed above, the config keys and environment variables, the console commands, the HTTP routes and the Blade widget component. A breaking change to any of them means a new major version.

## License

MIT, see [LICENSE](LICENSE).
