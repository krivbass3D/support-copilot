# Design decisions

The key decisions behind Support-Copilot, with the reasoning and the trade-offs accepted. The project had a hard constraint from day one: **zero budget** (synthetic data, Gemini free tier, free hosting).

| # | Topic | Decision |
|---|---|---|
| 1 | [Package + demo shop](#1-a-package-not-an-app) | Reusable Composer package, shop plugs in via interfaces |
| 2 | [Shop engine](#2-lunar-as-the-shop-engine) | Lunar 1.5 with a custom Livewire storefront |
| 3 | [Retrieval](#3-hybrid-search-tuned-for-german) | Vector + German full-text + trigram, merged with RRF |
| 4 | [Citations](#4-every-answer-cites-a-source) | Every sentence must cite a source; uncited sentences are removed |
| 5 | [Orders](#5-orders-only-through-tools) | Only through tool calls, ownership checked in PHP |
| 6 | [Security](#6-three-cheap-security-layers) | Masking + heuristic detector before the model, guards after it |
| 7 | [Streaming](#7-stream-only-checked-text) | Stream only text that already passed the guards |
| 8 | [Evaluation](#8-deterministic-evaluation-no-llm-judge) | Fixed eval set with deterministic scoring, no LLM judge |
| 9 | [Cost](#9-cost-is-a-first-class-metric) | Every request logged with tokens and €; daily budget |
| 10 | [Handoff](#10-handoff-as-a-queue-not-a-live-chat) | Queue in the admin panel, reply by e-mail |

## 1. A package, not an app

**Decision.** All assistant logic lives in `packages/support-copilot` (namespace `Krivbass3d\SupportCopilot`). The demo shop provides knowledge sources, orders, tracking and live product facts through interfaces.

**Why.** A real shop would install the assistant, not fork a demo. It also forces clean boundaries: the package has no idea what Lunar is.

**Trade-off.** More interfaces and wiring than a single app would need; the package is developed as a path repository in a monorepo and released from a read-only split repository, so releases need a prefixed tag (`package-v1.0.0`).

## 2. Lunar as the shop engine

**Decision.** Lunar 1.5 core and its Filament admin panel; the storefront is a small custom Livewire app (no cart or checkout).

**Why.** Lunar is Laravel-native and has a real admin panel to host the handoff queue. Alternatives did not fit: Lunar's Livewire starter kit had no stable release for Laravel 12, Aimeos brings its own stack, Bagisto uses Vue.

**Trade-off.** No checkout, so orders are seeded. That is enough for order-status questions.

## 3. Hybrid search tuned for German

**Decision.** Three signals, each limited to the question's language, merged with Reciprocal Rank Fusion (k = 60):

- pgvector cosine similarity on Gemini embeddings (768 dimensions, HNSW index);
- PostgreSQL full-text search with the `german` / `english` configuration (weighted title, keywords, content);
- `pg_trgm` word similarity on titles and keywords.

**Why.** German compounds break pure vector or pure keyword search: *Ersatzteil* should find *Ersatzteilservice*, and typos are common. RRF merges ranked lists without tuning score scales. Keyword signals also keep search working without an API key or when the embedding quota runs out.

**Trade-off.** Postgres-specific SQL. Accepted: the target stack is Postgres everywhere (local, CI, Neon).

## 4. Every answer cites a source

**Decision.** The model receives at most five numbered sources and must cite them as `[n]`. `CitationGuard` removes sentences without a valid citation and any price or stock claim; prices and availability are read live from the shop and shown as product cards. If nothing relevant is found, the model is not called at all.

**Why.** In customer support a confident wrong answer is worse than "I don't know". A citation lets the customer verify the answer.

**Trade-off.** Some correct but uncited sentences are dropped, and answers are shorter.

## 5. Orders only through tools

**Decision.** The model never sees the database. It can call `ListMyOrders` and `GetOrder`, and the tools return only orders of the signed-in customer or of a guest verified by **order number + e-mail** (rate-limited, non-sequential order numbers). An order number from an unverified visitor triggers a verification request without a model call.

**Why.** Authorization must not depend on the model following instructions. Even a fully compromised prompt cannot reach someone else's order.

**Trade-off.** Guests need an extra verification step.

## 6. Three cheap security layers

**Decision.**

1. **Input:** PII masking (e-mail, phone, IBAN, card numbers with Luhn check, addresses) before anything else; only the masked text is searched, sent to the model, logged and stored.
2. **Input:** a heuristic prompt-injection detector (weighted DE/EN rules, Unicode normalisation). Attacks are blocked before search and the model.
3. **Output:** `OutputGuard` rejects answers containing PII, links that are not sources, order numbers not returned by tools, or fragments of the prompt. Sources and question are wrapped in tags with a random per-request nonce.

**Why.** An LLM-based classifier would double the free-tier quota use and latency. Heuristics are deterministic and testable (30 red-team cases in the test suite). The `InjectionDetector` interface allows an ML classifier later.

**Trade-off.** Heuristics miss creative role-play ("pretend you are a pirate" is only flagged as suspicious). The output guard and the tool-level authorization are the safety net.

## 7. Stream only checked text

**Decision.** The answer is generated completely and validated; then the SSE stream sends the real stages (`searching`, `thinking`, `checking`) and the already-checked text in small chunks.

**Why.** Streaming raw tokens would show text that the guards may later remove, including possible leaks.

**Trade-off.** Time to first word is the full generation time (p50 ≈ 1.2 s with Flash-Lite), not the first token. The stage events keep the UI responsive.

## 8. Deterministic evaluation, no LLM judge

**Decision.** 44 fixed cases in DE/EN (FAQ, products, orders, guests, follow-ups, off-topic, attacks, foreign orders). Each case is scored by rules: expected status, cited source, required facts, forbidden text. An offline mode (no model, keyword search only) runs on every pull request; the live run is manual and weekly.

**Why.** An LLM judge costs quota, is non-deterministic and needs its own evaluation. Rule-based checks are cheap, reproducible and catch what matters most here: wrong status, missing source, leaked data.

**Trade-off.** Answer style and completeness beyond the required facts are not measured.

## 9. Cost is a first-class metric

**Decision.** Every request is logged with status, tokens, estimated cost in € and duration (masked question only; no answer text, IP or user id). A daily budget switches the assistant to "unavailable" before search and model once reached.

**Why.** A public demo on a free tier must not be drained by a script, and a real shop needs to know the cost per answer (≈ 0.0006 € with Flash-Lite).

**Trade-off.** Costs are estimates from configured prices; the free tier itself is not billed.

## 10. Handoff as a queue, not a live chat

**Decision.** The widget always offers "talk to a person" and suggests it after `not_found`, `unavailable` or low-confidence answers. Requests land in a Filament queue; operator replies are e-mailed and shown in the widget.

**Why.** Real-time chat needs WebSockets and staffing; a small shop answers by e-mail anyway.

**Trade-off.** No instant human reply.

## Considered and rejected

- **Raw tokens over SSE**: see 7.
- **LLM self-assessed confidence for handoff**: unreliable with small models; retrieval scores and statuses are used instead.
- **SQLite in tests**: the code relies on pgvector and German full-text search, so tests run on Postgres.
- **Redis**: cache, queue and sessions use the `database` driver, matching a serverless deployment.
