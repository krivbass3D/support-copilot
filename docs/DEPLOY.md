# Deployment: Google Cloud Run + Neon

The public demo runs as one container on **Cloud Run** (`europe-west3`, Frankfurt) with **Neon** Postgres 17 + pgvector (AWS `eu-central-1`, Frankfurt). Everything is scripted in [`deploy/cloudrun.sh`](../deploy/cloudrun.sh).

## Architecture

| Part | What | Notes |
|---|---|---|
| Image | [`Dockerfile`](../Dockerfile) on `serversideup/php:8.4-fpm-nginx` | multi-stage: Composer `--no-dev`, Vite build, nginx + PHP-FPM on port 8080, non-root |
| Build | Cloud Build → Artifact Registry | own build service account (`*-build`) |
| Service | Cloud Run `support-copilot` | public, min 0 / max 2 instances, 512 MiB, startup CPU boost |
| Jobs | Cloud Run Jobs from the same image | `init` (migrate, seed, index), `migrate`, `reset` (`demo:reset`), `prune` (`copilot:prune`), `reindex` (`copilot:index --changed`) |
| Schedule | Cloud Scheduler | `demo:reset` 03:00, `copilot:index --changed` 03:15 and `copilot:prune` 03:30 Europe/Berlin |
| Secrets | Secret Manager | `app-key`, `db-url`, `gemini-api-key`, `demo-admin-password`; read only by the `*-run` account |
| Database | Neon, direct connection (no pooler) | at most 2 instances, so pooling is not needed |

Runtime settings: `APP_DEBUG=false`, `LOG_CHANNEL=stderr` (Cloud Logging), `QUEUE_CONNECTION=sync`, sessions and cache in Postgres, `SUPPORT_COPILOT_DEBUG_OUTPUT=false`, daily budget 1 €. Migrations never run on container start; they run as a job.

## First deployment

Prerequisites: `gcloud` signed in (`gcloud auth login --no-launch-browser` in WSL), a project with billing, a Neon project in Frankfurt.

```bash
gcloud config set project <project-id>
./deploy/cloudrun.sh setup      # APIs, Artifact Registry, service accounts, IAM
./deploy/cloudrun.sh secrets    # hidden prompts: Neon URL, Gemini key, admin password; APP_KEY is generated
./deploy/cloudrun.sh build      # Cloud Build, ~3-5 min
./deploy/cloudrun.sh jobs
./deploy/cloudrun.sh init       # migrate + seed + index on Neon
./deploy/cloudrun.sh deploy     # prints the URL
./deploy/cloudrun.sh schedule
```

## Updating

**Automatic:** [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) runs after a successful CI run on `main` (push): Cloud Build (image tagged with the commit SHA) → jobs → `migrate` job → service → smoke test. It can also be started by hand (*Actions → Deploy → Run workflow*), optionally with `demo:reset` for changed help pages, products or seeders.

GitHub signs in without a key through Workload Identity Federation. `./deploy/cloudrun.sh ci` creates the pool `github`, the provider (accepts only this repository's id and `refs/heads/main`) and the `*-deployer` account (Cloud Run admin, Cloud Build editor, the Cloud Build bucket, act-as the run and build accounts). Nothing to store in GitHub secrets.

**By hand** from an up-to-date `main`:

```bash
./deploy/cloudrun.sh build && ./deploy/cloudrun.sh jobs
gcloud run jobs execute support-copilot-migrate --region europe-west3 --wait   # only if there are new migrations
./deploy/cloudrun.sh deploy
```

Rotate a secret: `./deploy/cloudrun.sh secrets` (empty input keeps a value), then `deploy` to pick up `latest`.

## Operations

- Logs: `gcloud logging read 'resource.labels.service_name=support-copilot' --limit 50`
- Reset now: `gcloud run jobs execute support-copilot-reset --region europe-west3`
- Model: `SUPPORT_COPILOT_LLM_MODEL` (default in the script `gemini-flash-lite-latest`, override with `LLM_MODEL=...`).

## Cost

Built for free tiers: Cloud Run scales to zero, Neon free plan suspends idle compute, Gemini cost is capped by the daily budget. Set a billing budget alert in the console (Billing → Budgets & alerts). The first request after idle takes a few seconds (container cold start plus Neon wake-up).
