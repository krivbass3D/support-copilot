# ADR-0014: Serverless deploy: Cloud Run and Neon

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Recorded from the code and project history; not previously written up.

## Context

Zero budget, EU data residency, and traffic that is mostly zero with occasional demo spikes.

## Decision

Cloud Run in `europe-west3`, Neon Postgres 17 in Frankfurt, Secret Manager for keys. Scheduled work runs as Cloud Run Jobs triggered by Cloud Scheduler (nightly demo reset, `copilot:index --changed`, `copilot:prune`). GitHub Actions deploys on push to `main` through Workload Identity Federation (no key file). Setup is scripted in `deploy/cloudrun.sh`.

## Consequences

**Positive**

- Near-zero cost, scales to zero, no servers to patch.
- Data stays in the EU.

**Negative**

- No long-running process for Laravel's scheduler, so each schedule is its own Scheduler job.
- Cold starts on the first request after idle.

## Alternatives considered

- A VPS: fixed monthly cost and server upkeep.
- Managed PaaS with a free tier: fewer EU regions or sleeping databases.
