# ADR-0011: Cost is a first-class metric

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

A public demo on a free tier must not be drained by a script, and a real shop needs to know the cost per answer.

## Decision

Every request is logged with status, tokens, estimated cost in € and duration (masked question only; no answer text, IP or user id). A daily budget switches the assistant to "unavailable" before search and model once reached. Each request reserves an estimated cost in an atomic counter, released when the real cost is logged.

## Consequences

**Positive**

- Predictable spend; concurrent requests cannot overshoot the budget.
- Cost per answer is visible (about 0.0006 € with Flash-Lite); a `BudgetExceeded` event lets the shop react.

**Negative**

- Costs are estimates from configured prices; the free tier itself is not billed.

## Alternatives considered

- Relying on the provider's quota alone: no per-day control and no cost figure per answer.
