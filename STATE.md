# State

- **Released:** v1.0.0 (steps 1–10 + step 12 docs, PR #13; devcontainer fix PR #14). Step 11 (deploy Cloud Run + Neon) in a separate thread, waits for the P1 fixes.
- **Current:** post-release refactor from the 07.12 review, in priority order.
- **Done (branch `fix/p1-guest-chat-debug`, pushed, PR pending):** item 1 — a verified guest's conversation continues only with the same verified order (`ConversationStore::find()`); handoff + operator-reply poll resolve the guest via `CustomerResolver` (widget sends `guest:{order,email}` from memory); `debug` in `/ask` and `/ask/stream` only with `SUPPORT_COPILOT_DEBUG_OUTPUT=true` + gate `support-copilot.debug` (`DebugAccess`).
- **Done (same branch, committed ee891c9):** item 2 — `AnswerService` (561 → 110 lines) runs `Answering/Pipeline` steps Guard → Retrieve → Generate → Verify over an `AnswerContext`; the step that ends an answer is debug `stage`; behaviour unchanged; `docs/ARCHITECTURE.md` updated.
- **Done (uncommitted, for branch `feat/embedding-cache-atomic-budget`):** item 3 — own query-embedding cache in `LaravelAiEmbedder::embedQuery()` (hit = no call, 0 tokens); `DailyBudget` (scoped) reserves `limits.budget_reserve_eur` in an atomic per-day cache counter in `GuardStep`, `RequestLogger::record()` releases it; `limits.budget_timezone` (empty = app tz) for budget/stats/log filter; README SSE note. 375 tests green.
- **Next:** 4) widget source (TS + Vite) + Playwright tests; 5) faster tests (`LazilyRefreshDatabase`, parallel Pest; full run ≈ 410 s); 6) failing eval cases "Und nach Österreich?" and "fehlende Spielfigur".
- **Hygiene (user runs):** 12 old remote `step-*` branches, 2 Dependabot PRs.
- **Live eval (06.12):** 42/44, status 97.7 %, source 95.8 %, p50 1.18 s, ≈ 0.00058 € per answer.
- **Gotcha:** files and `.git` refs often end up root-owned → `wsl -u root -e bash -lc "chown -R bilaiunix:bilaiunix /home/bilaiunix/projects/support-copilot"`.
