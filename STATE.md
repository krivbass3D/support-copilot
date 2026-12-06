# State

- **Current step:** 8 — operator handoff + Filament queue + follow-up questions, implemented on branch `step-8-handoff` (uncommitted), waiting for user review and commit.
- **Done:** steps 1–7 (… security PR #8, chat widget PR #9).
- **Conversations:** tables `support_copilot_conversations` / `_messages` (customer text PII-masked, contact e-mail encrypted, widget holds only a random token, DB stores its SHA-256). `ConversationStore` + `Chat`; `/ask` and `/ask/stream` take and return `conversation`.
- **Follow-ups:** last 3 Q/A pairs go to the LLM in a `<history-nonce>` block; a follow-up of ≤ 8 words is searched with the previous question, and the sources the previous answer cited come first (`carried_sources`).
- **Handoff:** `POST /support-copilot/handoff` (e-mail required for guests), `POST /support-copilot/conversation` (operator replies, 30/min). Suggested after not_found/unavailable or a vector-only low score (< 0.7). Widget: person button, suggestion link, form, polls replies every 30 s.
- **Admin:** `SupportCopilotPlugin` in the Lunar panel → "Support-Anfragen" (badge, status filter, transcript, take / reply by e-mail `OperatorReply` / resolve / reopen).
- **Live check:** 17 questions with Gemini: DE/EN follow-ups understood, guest order follow-up OK, attack blocked and kept out of history, handoff → operator reply in widget + Mailpit.
- **Checks:** doctor, Pint, Larastan green; 333 tests green (434 s locally; `composer test` hits Composer 300 s timeout, ran via `sail artisan test`).
- **Open:** "Und nach Österreich?" after an answer that already named Austria → model answers about returns; daily budget limit, request/cost log, retention cleanup → step 9.
- **Next:** user review → commit + PR `step-8-handoff` → step 9.
