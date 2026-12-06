# State

- **Current step:** 9 — request/cost log, daily budget, retention cleanup, implemented on branch `step-9-usage-log` (uncommitted), waiting for user review and commit.
- **Done:** steps 1–8 (… chat widget PR #9, handoff + follow-ups PR #10).
- **Log:** table `support_copilot_requests` (masked question ≤ 500, channel api/stream/cli, status, reason, model, LLM + embedding tokens, `cost_eur`, duration, tool names; no answer/IP/user id). `Usage\RequestLogger` in `Chat::ask` and `copilot:ask`; `UsageMeter` counts question embeddings (estimate 4 chars/token when Gemini reports none).
- **Cost:** `usage.prices` EUR per 1M tokens (0.23 / 1.38 / 0.14). Live: ≈ 0.0004 € per answer.
- **Budget:** `SUPPORT_COPILOT_DAILY_BUDGET_EUR` (0 = off, `.env.example` = 1). Over the limit → `unavailable`, reason `daily_budget`, own text + operator suggestion, no search/LLM.
- **Cleanup:** `copilot:prune [--dry-run]`, scheduled daily 03:00: log > 30 days, idle conversations > `retention_days` except open/in-progress handoffs. Cloud Run needs Cloud Scheduler → `schedule:run` (deploy step).
- **Admin:** "Assistent-Log" (read-only, filters) + `UsageStatsWidget` (requests, % answered, € / % of limit) on the log and on Support-Anfragen. Doctor: "Request log" row.
- **Checks:** doctor, Pint, Larastan green; 344 tests green (393 s via `sail artisan test`).
- **Open:** "Und nach Österreich?" follow-up issue from step 8 still open.
- **Next:** user review → commit + PR `step-9-usage-log` → step 10 (eval set + metrics).
