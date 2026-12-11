# ADR-0007: Three cheap security layers

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

The assistant is public and takes free text. An LLM-based classifier would double the free-tier quota use and the latency.

## Decision

1. **Input:** PII masking (e-mail, phone, IBAN, card numbers with Luhn check, addresses) before anything else; only the masked text is searched, sent to the model, logged and stored.
2. **Input:** a heuristic prompt-injection detector (weighted DE/EN rules, Unicode normalisation). Attacks are blocked before search and the model.
3. **Output:** `OutputGuard` rejects answers containing PII, links that are not sources, order numbers not returned by tools, or fragments of the prompt. Sources and question are wrapped in tags with a random per-request nonce.

## Consequences

**Positive**

- Deterministic and testable: 30 red-team cases run in the test suite.
- The `InjectionDetector` interface allows an ML classifier later.

**Negative**

- Heuristics miss creative role-play ("pretend you are a pirate" is only flagged as suspicious). The output guard and tool-level authorization ([ADR-0006](0006-orders-only-through-tools.md)) are the safety net.

## Alternatives considered

- An LLM classifier on every request: better recall, but double cost and latency.
