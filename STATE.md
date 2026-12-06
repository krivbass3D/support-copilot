# State

- **Current step:** 10 — eval set, metrics page, eval in CI; implemented on branch `step-10-eval` (uncommitted), waiting for user review and commit.
- **Done:** steps 1–9 (… handoff PR #10, request log + daily budget PR #11).
- **Eval set:** `database/data/eval/answers.json`, 44 cases DE/EN (faq, product, order, guest, followup, offtopic, attack, foreign); deterministic scoring (status, cited source, required facts, forbidden text).
- **Command:** `copilot:eval [--limit] [--only=] [--offline] [--json]` → table `support_copilot_eval_runs`; exits 1 below thresholds (live: status ≥ 85 %, source ≥ 85 %, attacks 100 %, no forbidden; offline: recall@5 ≥ 80 %, 0 false blocks).
- **Budget:** eval requests logged with channel `eval`, excluded from daily budget and usage stats (`RequestLog::production()`).
- **Page:** `/support-copilot/metrics/{de|en}` (toggle `SUPPORT_COPILOT_METRICS_PAGE`): latest run + 7-day log aggregates.
- **CI:** `ci.yml` step "Eval (offline)"; `eval.yml` live (manual + Mondays), needs repo secret `GEMINI_API_KEY`; `composer test` without process timeout.
- **Live result (dev):** 42/44, status 97.7 %, source 95.8 %, p50 1.1 s, ≈ 0.00055 € per answer.
- **Open:** follow-up "Und nach Österreich?" still fails; "fehlende Spielfigur" → `needs_verification` (model treats it as an order question).
- **Next:** user review → add secret → commit + PR `step-10-eval` → step 11 (deploy: Cloud Run + Neon).
