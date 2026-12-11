# Design decisions

The key decisions behind Support-Copilot are recorded as **Architecture Decision Records** in [docs/adr/](adr/README.md), each with context, consequences and the alternatives that were considered. The project had a hard constraint from day one: **zero budget** (synthetic data, Gemini free tier, free hosting).

This page keeps the original short list, so older links still work.

| # | Topic | Decision | ADR |
|---|---|---|---|
| 1 | [Package + demo shop](#1-a-package-not-an-app) | Reusable Composer package, shop plugs in via interfaces | [0001](adr/0001-package-and-demo-shop-in-one-monorepo.md) |
| 2 | [Shop engine](#2-lunar-as-the-shop-engine) | Lunar 1.5 with a custom Livewire storefront | [0002](adr/0002-lunar-as-the-shop-engine.md) |
| 3 | [Retrieval](#3-hybrid-search-tuned-for-german) | Vector + German full-text + trigram, merged with RRF | [0004](adr/0004-hybrid-search-with-rrf.md) |
| 4 | [Citations](#4-every-answer-cites-a-source) | Every sentence must cite a source; uncited sentences are removed | [0005](adr/0005-every-sentence-cites-a-source.md) |
| 5 | [Orders](#5-orders-only-through-tools) | Only through tool calls, ownership checked in PHP | [0006](adr/0006-orders-only-through-tools.md) |
| 6 | [Security](#6-three-cheap-security-layers) | Masking + heuristic detector before the model, guards after it | [0007](adr/0007-three-cheap-security-layers.md) |
| 7 | [Streaming](#7-stream-only-checked-text) | Stream only text that already passed the guards | [0008](adr/0008-stream-only-checked-text.md) |
| 8 | [Evaluation](#8-deterministic-evaluation-no-llm-judge) | Fixed eval set with deterministic scoring, no LLM judge | [0010](adr/0010-deterministic-evaluation-no-llm-judge.md) |
| 9 | [Cost](#9-cost-is-a-first-class-metric) | Every request logged with tokens and €; daily budget | [0011](adr/0011-cost-is-a-first-class-metric.md) |
| 10 | [Handoff](#10-handoff-as-a-queue-not-a-live-chat) | Queue in the admin panel, reply by e-mail | [0012](adr/0012-handoff-as-a-queue-not-live-chat.md) |

Decisions recorded later, only as ADRs: [0003 PostgreSQL everywhere, no Redis](adr/0003-postgresql-everywhere-no-redis.md), [0009 Answer logic as a four-step pipeline](adr/0009-answer-logic-as-a-four-step-pipeline.md), [0013 Provider-agnostic LLM via the Laravel AI SDK](adr/0013-provider-agnostic-llm-via-laravel-ai-sdk.md), [0014 Serverless deploy: Cloud Run and Neon](adr/0014-serverless-deploy-cloud-run-and-neon.md).

## 1. A package, not an app

All assistant logic lives in `packages/support-copilot`; the shop plugs in through interfaces. See [ADR-0001](adr/0001-package-and-demo-shop-in-one-monorepo.md).

## 2. Lunar as the shop engine

Lunar 1.5 core and Filament admin, a small Livewire storefront without checkout. See [ADR-0002](adr/0002-lunar-as-the-shop-engine.md).

## 3. Hybrid search tuned for German

pgvector + German/English full-text + trigram, merged with Reciprocal Rank Fusion. See [ADR-0004](adr/0004-hybrid-search-with-rrf.md).

## 4. Every answer cites a source

At most five numbered sources; uncited sentences and price or stock claims are removed. See [ADR-0005](adr/0005-every-sentence-cites-a-source.md).

## 5. Orders only through tools

The model calls `ListMyOrders` / `GetOrder`; ownership is checked in PHP. See [ADR-0006](adr/0006-orders-only-through-tools.md).

## 6. Three cheap security layers

PII masking and a heuristic injection detector before the model, `OutputGuard` after it. See [ADR-0007](adr/0007-three-cheap-security-layers.md).

## 7. Stream only checked text

Generate, verify, then stream stages and checked text. See [ADR-0008](adr/0008-stream-only-checked-text.md).

## 8. Deterministic evaluation, no LLM judge

44 fixed DE/EN cases scored by rules, offline on every pull request. See [ADR-0010](adr/0010-deterministic-evaluation-no-llm-judge.md).

## 9. Cost is a first-class metric

Every request logged with tokens and €, with a daily budget. See [ADR-0011](adr/0011-cost-is-a-first-class-metric.md).

## 10. Handoff as a queue, not a live chat

Requests land in a Filament queue, replies go by e-mail. See [ADR-0012](adr/0012-handoff-as-a-queue-not-live-chat.md).

## Considered and rejected

Rejected options are listed under "Alternatives considered" in each ADR: raw token streaming ([0008](adr/0008-stream-only-checked-text.md)), LLM self-assessed confidence for handoff ([0012](adr/0012-handoff-as-a-queue-not-live-chat.md)), SQLite in tests and Redis ([0003](adr/0003-postgresql-everywhere-no-redis.md)).
