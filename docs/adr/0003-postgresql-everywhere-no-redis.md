# ADR-0003: PostgreSQL everywhere, no Redis

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Recorded from the code and project history; not previously written up.

## Context

Search needs pgvector and German full-text search. Hosting is serverless with a free managed Postgres (Neon), and the budget is zero.

## Decision

PostgreSQL is used locally, in CI, in tests and in production. Cache, queue and sessions use Laravel's `database` driver. Tests do not use SQLite.

## Consequences

**Positive**

- One data store to run, back up and reason about.
- Tests run against the same SQL that production runs.

**Negative**

- Postgres-specific SQL: the package requires Postgres with the `vector` and `pg_trgm` extensions.
- Database-backed cache and queue are slower than Redis; acceptable at this traffic.

## Alternatives considered

- SQLite in tests: the code relies on pgvector and German full-text search, so tests would not exercise the real queries.
- Redis for cache, queue and sessions: another paid service that does not fit a scale-to-zero deployment.
