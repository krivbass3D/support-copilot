# ADR-0010: Deterministic evaluation, no LLM judge

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

Prompt and model changes need a regression check. An LLM judge costs quota, is non-deterministic and needs its own evaluation.

## Decision

44 fixed cases in DE/EN (FAQ, products, orders, guests, follow-ups, off-topic, attacks, foreign orders). Each case is scored by rules: expected status, cited source, required facts, forbidden text. An offline mode (no model, keyword search only) runs on every pull request; the live run is manual and weekly. Thumbs-down feedback can be exported as eval candidates.

## Consequences

**Positive**

- Cheap, reproducible CI gate that catches what matters most here: wrong status, missing source, leaked data.

**Negative**

- Answer style and completeness beyond the required facts are not measured.

## Alternatives considered

- An LLM judge: measures style, but costs quota and gives different scores on each run.
