# State

- **12.12, portfolio step 4:** one-pager for recruiters (EN, AI/LLM engineer, honest metrics) in `docs/one-pager/index.html` → Pages `/one-pager/`, A4 print checked. What not to disclose publicly is kept in Claude memory only (this file is public). Next: step 5 (article, post, carousel), separate thread.
- **Done 12.12, step 3:** Pest `arch()` rules (package 10, app 3), `docs/BUG_RULES.md` (13 rows), tool-round limit tested (PR #35 merged). Gap: FAQ `#passwort-vergessen` describes missing features.
- **Done 11.12, portfolio step 2:** 14 ADRs in `docs/adr/`, Mermaid context diagrams in `docs/ARCHITECTURE.md` (PR #34 merged).
- **Done 11.12: Cloud Run reindex** — job `support-copilot-reindex` (`copilot:index --changed`) created by `cloudrun.sh jobs`, runs after every deploy (PR #33) and nightly 03:15 Europe/Berlin (Scheduler `support-copilot-nightly-reindex`, created). First Actions auto-deploy green (run 48885057907, 5a1ef94). `deploy/cloudrun.sh` already 100755. Operator modal "Antwort mit Entwurf" checked locally in a real browser: works.
- **Earlier (10.12):** package v1.0.0 on Packagist `krivbass3d/support-copilot` (split repo `krivbass3D/laravel-support-copilot`); stack merged (PR #25–#32).
- **Next:** cosmetic modal fixes: (a) Zusammenfassung comes in English and in first person, should be German (admin locale) and describe the customer request; (b) Cyrillic renders in a fallback font; (c) optional: show only cited sources. Investigate `llm_error` (Assistent-Log 10.12 11:52, "Wie lange dauert die Lieferung nach Österreich?") and 27 % "Nicht beantwortet".
- **Release flow:** push to main → split repo main; tag `package-vX.Y.Z` → `vX.Y.Z` (secret `PACKAGE_SPLIT_TOKEN` set). WSL PHP is 8.1 → package checks via Docker `composer:latest`; `gh` not installed.
- **Demo:** https://support-copilot-9843100504.europe-west3.run.app (Cloud Run europe-west3, Neon PG17; model `gemini-flash-lite-latest`; free trial billing ends 09.03.2027).
- **Open:** Filament untested in a clean app; PKSA-t3j2 reported for Laravel 12.76 (unused API).
- **Later:** faster tests; failing eval cases "Und nach Österreich?" and "fehlende Spielfigur"; PL/TR/UK guard words; per-user budget (P2).
- **Package tests:** `sail exec -e DB_HOST=pgsql laravel.test bash -c "cd packages/support-copilot && composer install && vendor/bin/pest"`; Playwright: Chromium at `/opt/pw` in Sail container (lost on rebuild).
- **Hygiene (Tanya):** old remote `step-*` branches, merged `fix/p1-guest-chat-debug`, Dependabot PRs. Merged local branches `docs/state-package-release`, `chore/reindex-scheduler`; optional `git remote set-url origin https://github.com/krivbass3D/support-copilot.git`, `rm -rf /tmp/pkg-verify`.
