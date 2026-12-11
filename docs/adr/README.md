# Architecture Decision Records

Each file records one architectural decision: the context, the decision, its consequences and the alternatives that were considered. The format is based on Michael Nygard's ADR template, with an extra Alternatives section.

| ADR | Decision | Status |
|---|---|---|
| [0001](0001-package-and-demo-shop-in-one-monorepo.md) | Package and demo shop in one monorepo | Accepted |
| [0002](0002-lunar-as-the-shop-engine.md) | Lunar as the shop engine | Accepted |
| [0003](0003-postgresql-everywhere-no-redis.md) | PostgreSQL everywhere, no Redis | Accepted |
| [0004](0004-hybrid-search-with-rrf.md) | Hybrid search tuned for German, merged with RRF | Accepted |
| [0005](0005-every-sentence-cites-a-source.md) | Every sentence cites a source | Accepted |
| [0006](0006-orders-only-through-tools.md) | Orders only through tools | Accepted |
| [0007](0007-three-cheap-security-layers.md) | Three cheap security layers | Accepted |
| [0008](0008-stream-only-checked-text.md) | Stream only checked text | Accepted |
| [0009](0009-answer-logic-as-a-four-step-pipeline.md) | Answer logic as a four-step pipeline | Accepted |
| [0010](0010-deterministic-evaluation-no-llm-judge.md) | Deterministic evaluation, no LLM judge | Accepted |
| [0011](0011-cost-is-a-first-class-metric.md) | Cost is a first-class metric | Accepted |
| [0012](0012-handoff-as-a-queue-not-live-chat.md) | Handoff as a queue, not a live chat | Accepted |
| [0013](0013-provider-agnostic-llm-via-laravel-ai-sdk.md) | Provider-agnostic LLM via the Laravel AI SDK | Accepted |
| [0014](0014-serverless-deploy-cloud-run-and-neon.md) | Serverless deploy: Cloud Run and Neon | Accepted |

The project had a hard constraint from day one: **zero budget** (synthetic data, Gemini free tier, free hosting). Many of these decisions follow from it.

Diagrams of the system are in [ARCHITECTURE.md](../ARCHITECTURE.md).

## Adding a new ADR

1. Copy [template.md](template.md) to `NNNN-short-title.md` with the next number.
2. Fill in Context, Decision, Consequences and Alternatives. Keep it to one page.
3. Add a row to the table above.
4. Never rewrite an accepted ADR to change the decision. Write a new one and set the old one's status to `Superseded by ADR-NNNN`.
