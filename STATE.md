# State

- **Current step:** 3 — indexing, implemented on branch `step-3-indexing`, waiting for user review and commit.
- **Done:** step 1 (skeleton), step 2 (data + storefront, PR #4); step 3: laravel/ai v1.5.0, `support_copilot_chunks` (pgvector 768 + German/English FTS), hybrid search (vector + FTS + pg_trgm, RRF), `copilot:index` / `copilot:search`, help + product sources (242 chunks, all embedded with Gemini), free-tier pacing (20 texts / 15 s, retries 30/60/90 s, progress saved per batch); retrieval mini-eval recall@5 24/24 with embeddings (22/24 keyword-only); doctor, 138 tests, Pint, Larastan green.
- **Next:** user review → commit + PR `step-3-indexing` → step 4 (Gemini RAG with source links).
