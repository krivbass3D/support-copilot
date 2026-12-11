# ADR-0004: Hybrid search tuned for German, merged with RRF

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

German compounds break pure vector or pure keyword search: *Ersatzteil* should find *Ersatzteilservice*, and typos are common. The API key may also be missing, or the embedding quota may run out.

## Decision

Three signals, each limited to the question's language, merged with Reciprocal Rank Fusion (k = 60):

- pgvector cosine similarity on Gemini embeddings (768 dimensions, HNSW index);
- PostgreSQL full-text search with the `german` / `english` configuration (weighted title, keywords, content);
- `pg_trgm` word similarity on titles and keywords.

## Consequences

**Positive**

- RRF merges ranked lists without tuning score scales.
- Keyword signals keep search working without an API key or when the embedding quota runs out.
- Retrieval recall on the eval set is 1.0 (see [EVAL.md](../EVAL.md)).

**Negative**

- Three queries per question, in Postgres-specific SQL (see [ADR-0003](0003-postgresql-everywhere-no-redis.md)).

## Alternatives considered

- Vector search only: misses compounds, exact product names and typos.
- A separate search engine (Elasticsearch, Meilisearch): another service to host and keep in sync.
