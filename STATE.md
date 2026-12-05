# State

- **Current step:** 7 — chat widget with streaming, implemented on branch `step-7-widget` (uncommitted), waiting for user review and commit.
- **Done:** steps 1–6 (skeleton; data + storefront PR #4; indexing PR #5; RAG PR #6; orders + tools PR #7; security PR #8).
- **Step 7:** `POST /support-copilot/ask/stream` (SSE: `status` searching/orders/thinking/checking → `delta` → `done` = `/ask` JSON, or `error`). Text is streamed only after CitationGuard + OutputGuard checked the full answer. `AnswerService::ask(..., $progress)`; shared `AskRequest` + `CustomerResolver`.
- **Widget:** vanilla JS in Shadow DOM, served by `GET /support-copilot/widget.js` (ETag); `<x-support-copilot::widget>` in `layouts/shop`; DE/EN strings in package `lang/`; config `widget.enabled|stream_delay_ms`. History in `sessionStorage` only, LLM gets the current question only; guest order check form (order + e-mail kept in page memory).
- **Live check:** 13 questions via stream → all as expected (2 attacks blocked, PII questions answered, order without check → verification); browser: stream, history restore, guest check with order card.
- **Checks:** doctor, 316 tests, Pint, Larastan green.
- **Open:** multi-turn context (follow-up questions) not supported; role-play prompts only "suspicious"; list_my_orders sometimes adds extra order cards; full suite ~390 s; log retention → step 9.
- **Next:** user review → commit + PR `step-7-widget` → step 8 (handoff + Filament queue).
