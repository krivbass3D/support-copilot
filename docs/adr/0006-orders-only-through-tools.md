# ADR-0006: Orders only through tools

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

Order questions need personal data. Authorization must not depend on the model following instructions.

## Decision

The model never sees the database. It can call `ListMyOrders` and `GetOrder`, and the tools return only orders of the signed-in customer or of a guest verified by **order number + e-mail** (rate-limited, non-sequential order numbers). Ownership is checked in PHP through `CustomerContext`. An order number from an unverified visitor triggers a verification request without a model call.

## Consequences

**Positive**

- Even a fully compromised prompt cannot reach someone else's order.

**Negative**

- Guests need an extra verification step.

## Alternatives considered

- Putting order data into the prompt: simple, but then the model decides what to reveal.
