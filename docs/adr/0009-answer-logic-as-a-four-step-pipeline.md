# ADR-0009: Answer logic as a four-step pipeline

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Recorded from the code and project history; not previously written up.

## Context

`AnswerService` grew into one large class that mixed security checks, search, the model call and validation. It was hard to test in parts and hard to explain.

## Decision

`AnswerService::ask()` runs four steps in order over a shared `AnswerContext`: `GuardStep`, `RetrieveStep`, `GenerateStep`, `VerifyStep` (`src/Answering/Pipeline`). Each step either passes the context on or ends with an answer and a reason. The step that stopped is logged as the request's stage.

## Consequences

**Positive**

- Each step can be tested alone.
- Debugging shows exactly where an answer stopped (blocked, not_found, llm_error, rejected by a guard).
- Cheap, deterministic checks run first; the paid model call only happens when there is something to cite.

**Negative**

- More classes and one more concept (`AnswerContext`) to learn.

## Alternatives considered

- Keeping one service class: fewer files, but growing branching and harder tests.
