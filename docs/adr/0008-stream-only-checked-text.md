# ADR-0008: Stream only checked text

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

Streaming raw model tokens would show text that the guards may later remove, including possible leaks.

## Decision

The answer is generated completely and validated. Then the SSE stream sends the real stages (`searching`, `thinking`, `checking`) and the already-checked text in small chunks.

## Consequences

**Positive**

- Nothing unchecked ever reaches the screen.
- The stage events keep the UI responsive.

**Negative**

- Time to first word is the full generation time (p50 about 1.2 s with Flash-Lite), not the first token.

## Alternatives considered

- Raw token streaming with a later "retract": faster first word, but leaked text has already been seen.
