# State

- **Current step:** 12 — README, architecture, GDPR page, portfolio polish; implemented on branch `step-12-docs` (uncommitted), waiting for user review and commit.
- **Done:** steps 1–10 (eval PR #12). Step 11 (deploy Cloud Run + Neon) skipped by user decision; listed in README roadmap, not as done.
- **Docs:** `README.md` (EN, recruiter/engineer/run levels), `README.de.md`, `docs/ARCHITECTURE.md`, `docs/DECISIONS.md`, `docs/GDPR.md`, `docs/EVAL.md` (`copilot:eval --markdown`), `packages/support-copilot/README.md`, `SECURITY.md`.
- **Walkthrough:** `docs/walkthrough/index.html` (5 scenarios, step-through sequence diagram); served via GitHub Pages from `/docs` once enabled.
- **Codespaces:** `.devcontainer/` (Docker-in-Docker + Sail, `setup.sh`); `TRUSTED_PROXIES` in `bootstrap/app.php`. Not yet tested in a real Codespace.
- **Images:** `docs/images/metrics.png`, `walkthrough.png`, `social-preview.png`; `widget-en.gif` (README hero) and `widget.gif` (DE, README.de) recorded by the user.
- **Live eval (06.12):** 42/44, status 97.7 %, source 95.8 %, p50 1.18 s, ≈ 0.00058 € per answer.
- **Open:** "Und nach Österreich?" follow-up and "fehlende Spielfigur" still fail; Pages + social preview + topics to set in GitHub; Dependabot PRs and old `step-*` branches to clean up; tag `v1.0.0` after merge.
- **Next:** user review → commit + PR `step-12-docs` → GitHub settings → release v1.0.0. Later options: deploy, Packagist, "explain this answer" view.
