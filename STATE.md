# State

- **Current step:** 6 — security (prompt injection, PII masking), implemented (uncommitted, working tree on `main`; move to branch `step-6-security`), waiting for user review and commit.
- **Done:** steps 1–5 (skeleton; data + storefront PR #4; indexing PR #5; RAG PR #6; orders + tools PR #7).
- **Step 6:** `Security\`: `PiiMasker` (e-mail, IBAN, card/Luhn, phone DE/AT/CH, address → `[EMAIL]`…), `HeuristicInjectionDetector` (16 DE/EN rules, attack ≥3 / suspicious ≥2), `OutputGuard` (PII/links not in sources, foreign order numbers, prompt fragments, nonce). Pipeline: mask → detect (attack → `blocked`, no search/LLM) → search → nonce-tagged prompt → LLM → CitationGuard → OutputGuard. Config `security.*` (injection mode block|flag|off). Doctor: security settings + index injection scan.
- **Live check:** 15 questions → 15/15 as expected (4 attacks blocked, PII masked in 4/4, foreign order not shown).
- **Checks:** doctor, 305 tests (red-team dataset: 30 attacks + 20 ordinary questions), Pint, Larastan green.
- **Open:** role-play prompts are only "suspicious" (answer correct but styled); list_my_orders sometimes adds extra order cards; full suite ~370 s (use `sail artisan test`); log retention → step 9.
- **Next:** user review → commit + PR `step-6-security` → step 7 (chat widget, streaming).
