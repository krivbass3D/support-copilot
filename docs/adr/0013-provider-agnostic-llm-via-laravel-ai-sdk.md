# ADR-0013: Provider-agnostic LLM via the Laravel AI SDK

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Recorded from the code and project history; not previously written up.

## Context

Models change, get renamed and get overloaded: the default `gemini-3.1-flash-lite` was replaced in production by `gemini-flash-lite-latest`. The package must also be usable by shops on other providers.

## Decision

LLM calls and embeddings go through the official Laravel AI SDK (`laravel/ai`). Provider and model are configuration (`SUPPORT_COPILOT_LLM_PROVIDER`, `SUPPORT_COPILOT_LLM_MODEL`, `SUPPORT_COPILOT_EMBEDDINGS_MODEL`). A `fake` provider gives keyword search and quotes the best source, so the package can be demoed without a key.

## Consequences

**Positive**

- Switching model or provider is a config change, not a code change.

**Negative**

- Tied to the SDK's abstractions and release cycle.

## Alternatives considered

- Calling the Gemini REST API directly: no dependency, but provider lock-in and hand-written retries and tool calling.
