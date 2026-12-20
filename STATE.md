# State

- **20.12, LinkedIn update (same branch, uncommitted):** RAG diagram `docs/images/rag-architecture.png` added to README "How it works" and ARCHITECTURE "Answer pipeline". Article (Claude Doc) got honest-wording suggestions + RAG diagram; both carousels say "0 data leaks · 5/5" instead of "100 % attacks blocked". Test count rechecked: 147 app + 294 package = 441 → "440+" in README and one-pager; 13 bug rules confirmed. Next: merge branch, then publish (article → carousel post → RAG carousel 3–5 days later).
- **20.12, portfolio review fixes (branch `docs/portfolio-review-fixes`):** honest wording (architecture protects, detector is a first filter, price-check gaps, cold start ~20 s, free-tier demo = fictional data only), `docs/EVAL.md` Limitations, FAQ `#passwort-vergessen` rewritten, 15 paraphrased multilingual attacks as non-gated category `attack_paraphrase` (offline detector rate 0/15). 97.7/95.8/44-case numbers are from 06.12 and stay until the first CI live eval run.
- **Done 12.12, portfolio step 4:** one-pager for recruiters in `docs/one-pager/index.html` → Pages `/one-pager/`. Next: step 5 (article, post, carousel), separate thread.
- **Done 12.12, step 3:** Pest `arch()` rules, `docs/BUG_RULES.md`, tool-round limit tested (PR #35).
- **Done 11.12:** 14 ADRs, Mermaid diagrams (PR #34); Cloud Run reindex job after every deploy and nightly (PR #33).
- **Earlier (10.12):** package v1.0.0 on Packagist `krivbass3d/support-copilot` (split repo `krivbass3D/laravel-support-copilot`).
- **Next:** first CI live eval run, then replace the numbers in README, one-pager and EVAL.md; show the latest eval report on the public metrics page (runs written by CI never reach the demo database).
- **Release flow:** push to main → split repo main; tag `package-vX.Y.Z` → `vX.Y.Z` (secret `PACKAGE_SPLIT_TOKEN` set). WSL PHP is 8.1 → package checks via Docker `composer:latest`; `gh` not installed.
- **Demo:** https://support-copilot-9843100504.europe-west3.run.app (Cloud Run europe-west3, Neon PG17; model `gemini-flash-lite-latest`; free trial billing ends 09.03.2027).
- **Open:** Filament untested in a clean app; PKSA-t3j2 reported for Laravel 12.76 (unused API).
- **Later:** faster tests; failing eval cases "Und nach Österreich?" and "fehlende Spielfigur"; PL/TR/UK guard words; per-user budget (P2).
- **Package tests:** `sail exec -e DB_HOST=pgsql laravel.test bash -c "cd packages/support-copilot && composer install && vendor/bin/pest"`; Playwright: Chromium at `/opt/pw` in Sail container (lost on rebuild).
