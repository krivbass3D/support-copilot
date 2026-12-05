# State

- **Current step:** 4 — Gemini RAG with source links, implemented on branch `step-4-rag`, waiting for user review and commit.
- **Done:** steps 1–3 (skeleton; data + storefront PR #4; indexing + hybrid search PR #5).
- **Step 4:** `AnswerService` (hybrid search → relevance gate: keyword hit or cosine ≥ 0.6 → numbered sources → `gemini-3.1-flash-lite` structured output → `CitationGuard` drops uncited sentences and product price/stock claims → live `ProductFacts` from Lunar). Named product + price question → DB product card. `copilot:ask`, `POST /support-copilot/ask` (stateless, rate limited). Live check 10 questions: 7 answered with valid links, off-topic/injection → not_found, no model prices.
- **Checks:** doctor, 166 tests, Pint, Larastan green.
- **Open:** full `composer test` takes ~270 s, close to Composer's 300 s process timeout (run `sail artisan test` or raise `process-timeout`); FAQ `#passwort-vergessen` still not demo-accurate.
- **Next:** user review → commit + PR `step-4-rag` → step 5 (orders, tool calling).
