# State

- **Current step:** 5 — orders + tool calling, implemented (uncommitted, working tree on `step-4-rag`; move to new branch `step-5-orders` from `main`), waiting for user review and commit.
- **Done:** steps 1–4 (skeleton; data + storefront PR #4; indexing PR #5; RAG PR #6).
- **Step 5:** `CustomerContext` (session user / guest verified by order no + e-mail / anonymous) decided in code; tools `get_order` (status, items, parcels, DHL mock events) and `list_my_orders` (users only); facts cited as `[O#]`, hidden in text, shown as DB order cards; anonymous + order question → `needs_verification` without LLM; wrong guest data → `order_not_found`, 5 fails/min per IP. Agent middleware forces `tool_choice=none` after 2 rounds (flash-lite looped otherwise).
- **Live check:** 14 questions (anon, guest, Anna, Lukas, red team, EN) → 14/14 as expected, no foreign order leaked.
- **Checks:** doctor, 187 tests, Pint, Larastan green.
- **Open:** full test suite ~350 s (> Composer 300 s timeout: use `sail artisan test`); list_my_orders sometimes adds extra order cards; FAQ `#passwort-vergessen` not demo-accurate.
- **Next:** user review → commit + PR `step-5-orders` → step 6 (prompt injection, PII masking).
