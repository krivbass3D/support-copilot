# Architecture

Support-Copilot is split into a **reusable Laravel package** (`packages/support-copilot`) and a **demo shop** (`app/`) that plugs its catalog, help pages and orders into the package through a few interfaces. The package never touches shop tables directly.

- [System context](#system-context)
- [Components](#components)
- [Answer pipeline](#answer-pipeline)
- [Data model](#data-model)
- [Extension points](#extension-points)
- [Code tour](#code-tour)

Why it is built this way: [Architecture Decision Records](adr/README.md).

For an interactive, step-by-step version of the pipeline see the [walkthrough page](https://krivbass3d.github.io/support-copilot/walkthrough/) (source: [docs/walkthrough](walkthrough/index.html)).

## System context

Who talks to the system. The copilot sits inside the shop and reaches the outside world only through Gemini, the carrier and e-mail. Gemini never sees the database: it gets only the masked question and the sources that were found.

```mermaid
flowchart LR
  customer(["Customer<br/>guest or signed in"])
  operator(["Shop operator"])
  subgraph shop["Laravel shop"]
    copilot["Support-Copilot<br/>package"]
    core["Shop core<br/>catalog, orders"]
  end
  gemini["Google Gemini<br/>answers + embeddings"]
  carrier["Carrier tracking<br/>DHL mock"]
  mail["E-mail"]
  customer -- "asks in the chat widget" --> copilot
  copilot -- "masked question + sources" --> gemini
  copilot -- "products, prices, orders<br/>via interfaces" --> core
  core -- "shipment events" --> carrier
  operator -- "works the handoff queue" --> copilot
  copilot -- "operator reply" --> mail
  mail --> customer
```

## Components

```mermaid
flowchart LR
    subgraph Browser
        W["Chat widget<br/>(vanilla JS, Shadow DOM)"]
    end

    subgraph Laravel["Laravel 12 app"]
        direction TB
        subgraph Package["support-copilot package"]
            HTTP["HTTP endpoints<br/>/ask, /ask/stream (SSE),<br/>/handoff, /conversation"]
            AS["AnswerService<br/>(pipeline)"]
            SEC["Security<br/>PiiMasker, InjectionDetector,<br/>CitationGuard, OutputGuard"]
            SRCH["HybridSearch<br/>vector + FTS + trigram, RRF"]
            TOOLS["Order tools<br/>ListMyOrders, GetOrder"]
            USAGE["Usage<br/>RequestLogger, DailyBudget"]
            FIL["Filament plugin<br/>handoff queue, request log"]
            EVAL["copilot:eval<br/>+ /metrics page"]
        end
        subgraph Shop["Demo shop (app/)"]
            KS["KnowledgeSources<br/>help pages, products"]
            OG["ShopOrderGateway<br/>+ DHL mock"]
            PF["ShopProductFacts<br/>live price & stock"]
            LUNAR["Lunar 1.5<br/>catalog, orders"]
        end
    end

    PG[("PostgreSQL 17<br/>+ pgvector")]
    GEM["Google Gemini<br/>LLM + embeddings"]

    W -- "question (SSE)" --> HTTP --> AS
    AS --> SEC
    AS --> SRCH --> PG
    AS --> TOOLS --> OG --> LUNAR
    AS --> PF --> LUNAR
    AS -- "masked prompt" --> GEM
    SRCH -- "query embedding" --> GEM
    AS --> USAGE --> PG
    KS -- "copilot:index" --> PG
    FIL --> PG
    EVAL --> AS
    LUNAR --> PG
```

| Part | Responsibility |
|---|---|
| Widget | Chat UI, streaming, citations as footnotes, guest order check, handoff form. History lives in `sessionStorage` and on the server behind a random token. |
| `AnswerService` | Orchestrates one answer: masking, injection check, budget, search, model call with tools, output checks. |
| `HybridSearch` | Three retrieval signals limited to the question's language, merged with Reciprocal Rank Fusion. |
| Order tools | The model can only call `ListMyOrders` / `GetOrder`; ownership is checked in PHP against the signed-in or verified customer. |
| Guards | `CitationGuard` drops uncited sentences and unsupported price/stock claims; `OutputGuard` rejects answers with PII, foreign links, unknown order numbers or prompt fragments. |
| Usage | Logs every request (masked question, tokens, cost, duration) and enforces a daily budget. Each request reserves an estimated cost in an atomic cache counter before search, so parallel requests cannot all pass the limit; the reservation is released once the real cost is logged. The budget day starts at midnight in `limits.budget_timezone`. Question embeddings are cached, a repeated question costs nothing. |
| Filament plugin | "Support-Anfragen" queue (claim, reply by e-mail, resolve) and a read-only request log with stats. |
| Eval | 44 fixed cases run through the same pipeline; results feed the public metrics page and CI. |

## Answer pipeline

Every question takes the same path. The cheap, deterministic checks run first, so attacks and over-budget requests never reach search or the model.

![RAG architecture of Support-Copilot: indexing and answering](images/rag-architecture.png)

In code the path is four steps in [`Answering/Pipeline`](../packages/support-copilot/src/Answering/Pipeline); `AnswerService::ask()` only runs them in order. Each step either passes an `AnswerContext` on or ends with an answer; the step that ended it is recorded as debug `stage` next to its `reason`.

| Step | Does | Ends with (reason) |
|---|---|---|
| `GuardStep` | PII masking, injection check, daily budget | `prompt_injection`, `daily_budget` |
| `RetrieveStep` | hybrid search, follow-up query + carried sources | `order_reference_without_context`, `order_question_without_context`, `no_relevant_sources` |
| `GenerateStep` | numbered sources in nonce tags → Gemini (+ order tools) | `llm_not_configured`, `llm_error`, `model_needs_order`, `model_not_answerable` |
| `VerifyStep` | CitationGuard, OutputGuard, product facts, order cards, handoff hint | `no_cited_sentences`, `output_guard`, or the answer |

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    participant W as Widget
    participant A as AnswerService
    participant S as Security
    participant H as HybridSearch
    participant DB as PostgreSQL
    participant G as Gemini
    participant T as Order tools

    C->>W: question
    W->>A: POST /ask/stream (+ conversation token)
    A->>S: mask PII (e-mail, phone, IBAN, card, address)
    A->>S: heuristic injection check
    alt attack
        A-->>W: status "blocked" (no search, no model)
    end
    A->>DB: reserve budget (spent today + open reservations ≤ limit?)
    alt over budget
        A-->>W: status "unavailable" + offer a human
    end
    W-->>C: "searching…"
    A->>G: embed masked question
    A->>H: vector + full-text + trigram
    H->>DB: three ranked lists → RRF
    alt nothing relevant
        A-->>W: "not_found" or "needs_verification" (no model)
    end
    W-->>C: "thinking…"
    A->>G: prompt: sources and question in nonce tags, last 3 turns
    opt order question
        G->>T: ListMyOrders / GetOrder
        T->>DB: only the current customer's orders
        T-->>G: order + DHL status
    end
    G-->>A: structured answer with [n] citations
    W-->>C: "checking…"
    A->>S: CitationGuard + OutputGuard
    alt guard fails
        A-->>W: status "blocked"
    end
    A->>DB: log request (masked question, tokens, €)
    A-->>W: checked text streamed in chunks + sources, products, orders
    W-->>C: answer with footnotes
```

Key points:

- **Only checked text is streamed.** The model's answer is completed and validated first; the SSE stream then sends real stage events and the already-checked text. Unchecked model output never reaches the browser.
- **The model never sees the database.** Order data comes only through tool calls, and the tools enforce ownership in code.
- **Prices and stock come from the shop, and the guard checks them.** They are read live from the shop (`ProductFacts`) and shown as product cards; `CitationGuard` drops sentences that cite a product and mention price or stock. Known gaps: a price in a language without price words (e.g. Polish) and a made-up price next to a help-page citation are not caught.
- **Follow-ups** ("Und nach Österreich?") are searched together with the previous question, and the previous answer's sources are carried over.

## Data model

```mermaid
erDiagram
    support_copilot_chunks {
        bigint id
        string source
        string source_key
        string locale
        string title
        text content
        jsonb keywords
        string url "with #anchor"
        vector embedding "768, HNSW cosine"
        regconfig ts_config "german / english"
        tsvector fts "generated: title A, keywords B, content C"
        char content_hash "incremental re-embedding"
    }
    support_copilot_conversations ||--o{ support_copilot_messages : has
    support_copilot_conversations ||--o{ support_copilot_requests : logs
    support_copilot_conversations {
        bigint id
        string token_hash "SHA-256 of widget token"
        string locale
        string customer_type
        bigint user_id
        string handoff_status
        string contact_email "encrypted"
        timestamp resolved_at
    }
    support_copilot_messages {
        bigint id
        string role "user / assistant / operator"
        text content "PII masked"
        string status
        jsonb meta
    }
    support_copilot_requests {
        bigint id
        string channel "api / stream / cli / eval"
        string status
        text question "masked, max 500 chars"
        int input_tokens
        int output_tokens
        decimal cost_eur
        int duration_ms
        jsonb tools
    }
    support_copilot_eval_runs {
        bigint id
        string mode "live / offline"
        string model
        int cases
        int passed
        boolean thresholds_passed
        jsonb metrics
        jsonb results
        string git_ref
    }
```

Retention: `copilot:prune` runs daily and deletes request-log rows older than 30 days and conversations idle for longer than `conversation.retention_days` (30), except open handoffs. See [GDPR.md](GDPR.md).

## Extension points

A shop integrates the package by binding a few interfaces (see [`AppServiceProvider`](../app/Providers/AppServiceProvider.php)):

| Interface | Demo implementation | Purpose |
|---|---|---|
| `Knowledge\KnowledgeSource` (tag `support-copilot.sources`) | `HelpKnowledgeSource`, `ProductKnowledgeSource` | Documents to index, each with a citable URL |
| `Answering\ProductFacts` | `ShopProductFacts` | Live price and availability |
| `Orders\OrderGateway` | `ShopOrderGateway` | Orders of a given customer, guest verification |
| `Orders\TrackingProvider` | `DemoDhlTracking` | Shipment events (mock DHL) |
| `Security\InjectionDetector` | `HeuristicInjectionDetector` (package default) | Swap for an ML classifier |
| `Embeddings\Embedder` | `LaravelAiEmbedder` / `NullEmbedder` | Embeddings provider (keyword-only without a key) |

How the pieces fit together in any Laravel shop: left, what a shop writes or configures; right, what it gets from Composer. Arrows from the package point at interfaces the shop implements.

```mermaid
flowchart LR
  subgraph yours["Any Laravel shop: what you add"]
    kb["Markdown help pages<br/>resources/support-copilot/de/*.md"]
    src["Your KnowledgeSource<br/>products, CMS pages"]
    facts["Your ProductFacts<br/>live price + stock"]
    gw["Your OrderGateway<br/>from copilot:make-order-gateway"]
    track["Your TrackingProvider"]
    listeners["Your listeners<br/>Slack, CRM, analytics"]
    layout["Blade layout<br/>x-support-copilot::widget"]
    panel["Filament panel<br/>SupportCopilotPlugin"]
  end
  subgraph pkg["Package krivbass3d/support-copilot"]
    install["copilot:install<br/>config, .env, migrations, admin"]
    core["Answer pipeline<br/>search, guards, tools, budget"]
    events["Events<br/>AnswerGiven, HandoffCreated,<br/>BudgetExceeded, FeedbackGiven,<br/>KnowledgeReindexed, CustomerDataErased"]
  end
  install -. "one-time setup" .-> core
  kb -- "copilot:index" --> core
  src -- "tagged support-copilot.sources" --> core
  core -- "asks" --> facts
  core -- "asks with CustomerContext" --> gw
  gw --> track
  core -- "dispatches" --> events
  events --> listeners
  layout -- "widget.js + SSE" --> core
  panel -- "queue, log, drafts" --> core
```

LLM and embeddings go through the official [Laravel AI SDK](https://laravel.com/docs/ai-sdk), so changing the provider is a config change.

## Code tour

Good files to start reading:

| File | Why |
|---|---|
| [`Answering/AnswerService.php`](../packages/support-copilot/src/Answering/AnswerService.php), [`Answering/Pipeline`](../packages/support-copilot/src/Answering/Pipeline) | The pipeline: Guard → Retrieve → Generate → Verify |
| [`Search/HybridSearch.php`](../packages/support-copilot/src/Search/HybridSearch.php) | Vector + German full-text + trigram in SQL, merged by [`ReciprocalRankFusion`](../packages/support-copilot/src/Search/ReciprocalRankFusion.php) |
| [`Security/PiiMasker.php`](../packages/support-copilot/src/Security/PiiMasker.php) | Masking of e-mail, IBAN, cards (Luhn), DE/AT/CH phones and addresses |
| [`Security/HeuristicInjectionDetector.php`](../packages/support-copilot/src/Security/HeuristicInjectionDetector.php) | Weighted DE/EN rules, Unicode normalisation |
| [`Answering/CitationGuard.php`](../packages/support-copilot/src/Answering/CitationGuard.php), [`Security/OutputGuard.php`](../packages/support-copilot/src/Security/OutputGuard.php) | What happens to the model's answer before anyone sees it |
| [`Tools/OrderToolbox.php`](../packages/support-copilot/src/Tools/OrderToolbox.php) | Order tools with ownership checks |
| [`Eval/Scorer.php`](../packages/support-copilot/src/Eval/Scorer.php) | Deterministic scoring of eval cases |
| [`tests/Datasets/RedTeam.php`](../tests/Datasets/RedTeam.php) | 30 attacks and 20 normal questions used in tests |
