# State

- **Done 10.12: package release v1.0.0** — `krivbass3d/support-copilot` on Packagist, auto-updated (split repo `krivbass3D/laravel-support-copilot`, tag `package-v1.0.0` → `v1.0.0` @ bdf4f60). Clean install verified in Docker: Laravel 13.46, laravel/ai 1.6.0, 11 `copilot:*` commands. Packagist badge in root README committed on branch `docs/packagist-badge` (f3ff09e).
- **Also done:** stack merged (PR #25–#30); package composer.json issues URL fixed; CHANGELOG [1.0.0] contains everything.
- **Next (Tanya):** commit STATE.md on `docs/packagist-badge`, push, PR, merge; optional: `git remote set-url origin https://github.com/krivbass3D/support-copilot.git`, delete local `chore/package-release`, `rm -rf /tmp/pkg-verify`. Next step (new thread): Cloud Run reindex Scheduler job, `deploy/cloudrun.sh` +x, operator modal check in a real browser.
- **Release flow:** push to main → split repo main; tag `package-vX.Y.Z` → `vX.Y.Z` (secret `PACKAGE_SPLIT_TOKEN` set). WSL PHP is 8.1 → package checks via Docker `composer:latest`; `gh` not installed.
- **Demo:** https://support-copilot-9843100504.europe-west3.run.app (Cloud Run europe-west3, Neon PG17; GCP `project-97ae6975-56d9-41f7-ab4`; model `gemini-flash-lite-latest`; free trial billing ends 09.03.2027).
- **Open:** Cloud Run has no `schedule:run` → auto-reindex needs a Scheduler job; first Actions deploy run not yet observed; `deploy/cloudrun.sh` needs `git update-index --chmod=+x`; operator draft modal checked only by render test, not in a real browser; Filament untested in a clean app; PKSA-t3j2 reported for Laravel 12.76 (unused API).
- **Later:** faster tests; failing eval cases "Und nach Österreich?" and "fehlende Spielfigur"; PL/TR/UK guard words; per-user budget (P2).
- **Package tests:** `sail exec -e DB_HOST=pgsql laravel.test bash -c "cd packages/support-copilot && composer install && vendor/bin/pest"`; Playwright: Chromium at `/opt/pw` in Sail container (lost on rebuild).
- **Hygiene (Tanya):** old remote `step-*` branches, merged `fix/p1-guest-chat-debug`, Dependabot PRs.
- **Gotcha:** files often end up root-owned → `wsl -u root -e bash -lc "chown -R bilaiunix:bilaiunix /home/bilaiunix/projects/support-copilot"`.
