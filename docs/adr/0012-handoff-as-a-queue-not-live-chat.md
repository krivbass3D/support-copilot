# ADR-0012: Handoff as a queue, not a live chat

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

Some questions need a person. Real-time chat needs WebSockets and staff on duty; a small shop answers by e-mail anyway.

## Decision

The widget always offers "talk to a person" and suggests it after `not_found`, `unavailable` or low-confidence answers. Requests land in a Filament queue; operator replies are e-mailed and shown in the widget. The operator can start from an AI draft with citations.

## Consequences

**Positive**

- Simple to run and honest about response times.

**Negative**

- No instant human reply.

## Alternatives considered

- Live chat over WebSockets: instant, but needs infrastructure and staffing.
- LLM self-assessed confidence to trigger handoff: unreliable with small models; retrieval scores and statuses are used instead.
