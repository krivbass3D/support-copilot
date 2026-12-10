# Changelog

All notable changes to this package are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Operator assist in the handoff queue: *reply with draft* prepares a summary, the customer's orders, sources and a cited reply draft (`OperatorAssistant`); logged with channel `operator`.
- One-line widget embed: a script tag pointing at `widget.js` (`data-locale`, `data-privacy-url`, `data-login-url`); the config comes from the new `GET /support-copilot/widget/config`.
- Questions per visitor and day (`SUPPORT_COPILOT_VISITOR_DAILY_QUESTIONS`, signed-in user by id, others by IP), so one visitor cannot use up the shared daily budget.

### Changed

- Widget source is now TypeScript (`resources/js`), built with Vite into the same `resources/dist/widget.js`; browser tests with Playwright.

## [1.0.0] - 2026-12-10

First public release. Supports PHP 8.3+ and Laravel 12 or 13.

### Added

- Answers with cited sources from your help pages and products (hybrid search: pgvector, full-text, trigram), in the language of the question.
- Order status and tracking through tool calls, limited to the customer's own orders; guest verification by order number and e-mail.
- PII masking, prompt-injection detection and output guards.
- Chat widget (Blade component, streaming, no build step) with 👍/👎 feedback.
- Human handoff with a Filament queue, request and cost log, daily budget, quality dashboard.
- `copilot:install`, Markdown help-page source, order gateway generator, demo mode without an API key.
- Events: `AnswerGiven`, `HandoffCreated`, `BudgetExceeded`, `KnowledgeReindexed`, `CustomerDataErased`.
- Eval set with offline and live runs, feedback export to eval drafts.
- GDPR export and deletion by e-mail, retention cleanup, scheduled auto-reindex.

[Unreleased]: https://github.com/krivbass3d/laravel-support-copilot/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/krivbass3d/laravel-support-copilot/releases/tag/v1.0.0
