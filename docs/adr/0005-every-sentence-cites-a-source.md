# ADR-0005: Every sentence cites a source

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

In customer support a confident wrong answer is worse than "I don't know". The customer should be able to check where an answer comes from.

## Decision

The model receives at most five numbered sources and must cite them as `[n]`. `CitationGuard` removes sentences without a valid citation and any price or stock claim. Prices and availability are read live from the shop (`ProductFacts`) and shown as product cards. If nothing relevant is found, the model is not called at all.

## Consequences

**Positive**

- Every shown sentence is verifiable; prices are never invented by the model.
- No model cost for questions without relevant sources.

**Negative**

- Some correct but uncited sentences are dropped, and answers are shorter.

## Alternatives considered

- Free-form answers with a source list at the end: cheaper to build, but no check that a sentence is backed.
