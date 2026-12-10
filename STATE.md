# State

- **Current step:** package release v1.0.0 (Packagist `krivbass3d/support-copilot`, split repo `krivbass3d/laravel-support-copilot`).
- **Done:** stack merged into main (PR #25–#29: GDPR/reindex, Laravel 12.76, per-visitor budget, widget TS, operator assist). Package `composer.json` support.issues fixed; CHANGELOG: all [Unreleased] items moved into [1.0.0] - 2026-12-10 (decided: first package tag is v1.0.0 with everything).
- **Next (Tanya):** branch `chore/package-release`, commit, PR, merge → check Actions "Package split" + "Package" green (split repo main already exists at 6105cea, no tags) → tag `package-v1.0.0` → submit to Packagist → verify `composer require krivbass3d/support-copilot` in a clean app + Packagist badge in README.
- **Release prerequisites:** secret `PACKAGE_SPLIT_TOKEN` (fine-grained PAT, Contents RW on split repo only); `gh` CLI not installed locally.
- **Demo:** https://support-copilot-9843100504.europe-west3.run.app (Cloud Run europe-west3, Neon PG17; GCP `project-97ae6975-56d9-41f7-ab4`; model `gemini-flash-lite-latest`; free trial billing ends 09.03.2027).
- **Open:** Cloud Run has no `schedule:run` → auto-reindex needs a Scheduler job; first Actions deploy run not yet observed; `deploy/cloudrun.sh` needs `git update-index --chmod=+x`; operator draft modal checked only by render test, not in a real browser; Filament untested in a clean app; PKSA-t3j2 reported for Laravel 12.76 (unused API).
- **Later:** faster tests; failing eval cases "Und nach Österreich?" and "fehlende Spielfigur"; PL/TR/UK guard words; per-user budget (P2).
- **Package tests:** `sail exec -e DB_HOST=pgsql laravel.test bash -c "cd packages/support-copilot && composer install && vendor/bin/pest"`; Playwright: Chromium at `/opt/pw` in Sail container (lost on rebuild).
- **Hygiene (Tanya):** old remote `step-*` branches, merged `fix/p1-guest-chat-debug`, Dependabot PRs.
- **Gotcha:** files often end up root-owned → `wsl -u root -e bash -lc "chown -R bilaiunix:bilaiunix /home/bilaiunix/projects/support-copilot"`.
