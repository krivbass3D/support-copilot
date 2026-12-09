# State

- **Released:** v1.0.0. Post-release items 1–3 (P1 guest chat + debug gate, pipeline split, embedding cache + atomic budget) merged to `main` in PR #16.
- **Step 11 done (uncommitted, branch `step-11-deploy` to create):** live demo https://support-copilot-9843100504.europe-west3.run.app (Cloud Run `europe-west3`, Neon PG17 Frankfurt, direct connection). Files: `Dockerfile`, `.dockerignore`, `.gcloudignore`, `deploy/cloudrun.sh`, `docs/DEPLOY.md`, `.github/workflows/deploy.yml` (auto-deploy after green CI on main, keyless via Workload Identity, deployer SA), README/README.de links, `fakerphp/faker` moved to `require` (seeders run in prod).
- **GCP:** project `project-97ae6975-56d9-41f7-ab4`; secrets `app-key`, `db-url`, `gemini-api-key`, `demo-admin-password`; jobs init/migrate/reset/prune; Scheduler reset 03:00, prune 03:30 Europe/Berlin (tested).
- **Model:** demo uses `gemini-flash-lite-latest`; `gemini-3.1-flash-lite` returned "overloaded" for hours on 08.12 (also locally). Config default unchanged.
- **Open:** first Actions deploy run not yet observed (verify after merge); Free trial billing ends 09.03.2027 (upgrade to keep the demo); Lunar admin credentials not published; `deploy/cloudrun.sh` needs `git update-index --chmod=+x`.
- **Skills (uncommitted):** `.claude/skills/` grill-me, grilling, handoff, tdd, pr (mattpocock/skills @1fffdf0, MIT, no agents/); rules in CLAUDE.md «Скиллы».
- **Next:** 4) widget source (TS + Vite) + Playwright; 5) faster tests; 6) failing eval cases "Und nach Österreich?" and "fehlende Spielfigur".
- **Hygiene (user runs):** old remote `step-*` branches, merged `fix/p1-guest-chat-debug`, Dependabot PRs.
- **Gotcha:** files and `.git` refs often end up root-owned → `wsl -u root -e bash -lc "chown -R bilaiunix:bilaiunix /home/bilaiunix/projects/support-copilot"`.
