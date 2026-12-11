#!/usr/bin/env bash
# Deploy Würfelhafen + Support-Copilot to Google Cloud Run (DB: Neon Postgres).
# Steps are idempotent; run them in order the first time:
#   ./deploy/cloudrun.sh setup      # APIs, Artifact Registry, service accounts
#   ./deploy/cloudrun.sh secrets    # asks for values, stores them in Secret Manager (nothing is printed)
#   ./deploy/cloudrun.sh build      # Cloud Build -> Artifact Registry
#   ./deploy/cloudrun.sh jobs       # Cloud Run Jobs: init (migrate+seed+index), reset (demo:reset), prune, reindex
#   ./deploy/cloudrun.sh init       # runs the init job once against Neon
#   ./deploy/cloudrun.sh deploy     # Cloud Run service (public)
#   ./deploy/cloudrun.sh schedule   # Cloud Scheduler: nightly demo:reset, copilot:index --changed, copilot:prune
#   ./deploy/cloudrun.sh ci         # keyless deploy access for GitHub Actions (.github/workflows/deploy.yml)
# Redeploy after code changes: build, jobs, deploy (GitHub Actions does this after CI on main).
set -euo pipefail

PROJECT_ID="${PROJECT_ID:-$(gcloud config get-value project 2>/dev/null)}"
REGION="${REGION:-europe-west3}"
SERVICE="${SERVICE:-support-copilot}"
REPO="${REPO:-support-copilot}"
IMAGE="${REGION}-docker.pkg.dev/${PROJECT_ID}/${REPO}/app:${TAG:-latest}"
RUN_SA="${SERVICE}-run@${PROJECT_ID}.iam.gserviceaccount.com"
SCHED_SA="${SERVICE}-scheduler@${PROJECT_ID}.iam.gserviceaccount.com"
BUILD_SA="${SERVICE}-build@${PROJECT_ID}.iam.gserviceaccount.com"
DEPLOY_SA="${SERVICE}-deployer@${PROJECT_ID}.iam.gserviceaccount.com"
TZ_SCHEDULE="${TZ_SCHEDULE:-Europe/Berlin}"
GITHUB_REPO="${GITHUB_REPO:-krivbass3D/support-copilot}"
WIF_POOL="${WIF_POOL:-github}"
WIF_PROVIDER="${WIF_PROVIDER:-support-copilot}"

project_number() { gcloud projects describe "$PROJECT_ID" --format 'value(projectNumber)'; }

# Secret Manager name -> environment variable.
SECRETS="APP_KEY=app-key:latest,DB_URL=db-url:latest,GEMINI_API_KEY=gemini-api-key:latest,DEMO_ADMIN_PASSWORD=demo-admin-password:latest"

die() { echo "Error: $*" >&2; exit 1; }
[ -n "$PROJECT_ID" ] || die "no project: run 'gcloud config set project <id>' or set PROJECT_ID"

# Deterministic service URL: https://<service>-<project number>.<region>.run.app
APP_URL="${APP_URL:-https://${SERVICE}-${PROJECT_NUMBER:-$(project_number)}.${REGION}.run.app}"

# Non-secret runtime settings.
ENV_VARS="APP_URL=${APP_URL},APP_ENV=production,APP_DEBUG=false,APP_TIMEZONE=Europe/Berlin,DB_CONNECTION=pgsql,\
LOG_CHANNEL=stderr,LOG_LEVEL=info,QUEUE_CONNECTION=sync,SESSION_DRIVER=database,SESSION_SECURE_COOKIE=true,\
CACHE_STORE=database,MAIL_MAILER=log,TRUSTED_PROXIES=*,SUPPORT_COPILOT_DEBUG_OUTPUT=false,\
SUPPORT_COPILOT_LLM_MODEL=${LLM_MODEL:-gemini-flash-lite-latest},SUPPORT_COPILOT_DAILY_BUDGET_EUR=1,SUPPORT_COPILOT_VISITOR_DAILY_QUESTIONS=30,SUPPORT_COPILOT_BUDGET_TIMEZONE=Europe/Berlin,DEMO_ADMIN_EMAIL=admin@support-copilot.test"

setup() {
  gcloud services enable run.googleapis.com artifactregistry.googleapis.com cloudbuild.googleapis.com \
    secretmanager.googleapis.com cloudscheduler.googleapis.com --project "$PROJECT_ID"

  gcloud artifacts repositories describe "$REPO" --location "$REGION" --project "$PROJECT_ID" >/dev/null 2>&1 \
    || gcloud artifacts repositories create "$REPO" --repository-format docker --location "$REGION" --project "$PROJECT_ID"

  for sa in "${SERVICE}-run" "${SERVICE}-scheduler" "${SERVICE}-build"; do
    gcloud iam service-accounts describe "${sa}@${PROJECT_ID}.iam.gserviceaccount.com" --project "$PROJECT_ID" >/dev/null 2>&1 \
      || gcloud iam service-accounts create "$sa" --project "$PROJECT_ID"
  done

  # The runtime account reads secrets; the scheduler account starts jobs.
  bind "$RUN_SA" roles/secretmanager.secretAccessor
  bind "$SCHED_SA" roles/run.invoker
  # Own build account: new projects no longer give the default compute account build rights.
  bind "$BUILD_SA" roles/cloudbuild.builds.builder
  echo "setup done"
}

bind() { # service account, role; retries because a new account takes a moment to become visible to IAM
  local i
  for i in 1 2 3 4 5 6; do
    gcloud projects add-iam-policy-binding "$PROJECT_ID" --member "serviceAccount:$1" \
      --role "$2" --condition None >/dev/null 2>&1 && { echo "granted $2 to $1"; return 0; }
    sleep $((i * 5))
  done
  die "could not grant $2 to $1"
}

put_secret() { # name, value from stdin
  if gcloud secrets describe "$1" --project "$PROJECT_ID" >/dev/null 2>&1; then
    gcloud secrets versions add "$1" --data-file=- --project "$PROJECT_ID" >/dev/null
  else
    gcloud secrets create "$1" --data-file=- --replication-policy automatic --project "$PROJECT_ID" >/dev/null
  fi
  echo "secret $1 stored"
}

secrets() {
  if ! gcloud secrets describe app-key --project "$PROJECT_ID" >/dev/null 2>&1; then
    printf 'base64:%s' "$(openssl rand -base64 32)" | put_secret app-key
  fi
  local v
  read -rsp "Neon connection string (postgresql://...?sslmode=require), empty = keep: " v; echo
  [ -z "$v" ] || printf '%s' "$v" | put_secret db-url
  read -rsp "Gemini API key, empty = keep: " v; echo
  [ -z "$v" ] || printf '%s' "$v" | put_secret gemini-api-key
  read -rsp "Demo admin password, empty = keep: " v; echo
  [ -z "$v" ] || printf '%s' "$v" | put_secret demo-admin-password
}

build() {
  # Explicit staging dir: with the default one gcloud lists all project buckets to check
  # ownership, which the deployer account is not allowed to do (it only has this bucket).
  gcloud builds submit --tag "$IMAGE" --project "$PROJECT_ID" --region "$REGION" \
    --service-account "projects/${PROJECT_ID}/serviceAccounts/${BUILD_SA}" \
    --default-buckets-behavior regional-user-owned-bucket \
    --gcs-source-staging-dir "gs://${PROJECT_ID}_${REGION}_cloudbuild/source" .
}

job() { # name, command, args (comma-separated), timeout
  local verb=create
  gcloud run jobs describe "$1" --region "$REGION" --project "$PROJECT_ID" >/dev/null 2>&1 && verb=update
  gcloud run jobs "$verb" "$1" --image "$IMAGE" --region "$REGION" --project "$PROJECT_ID" \
    --service-account "$RUN_SA" --set-env-vars "$ENV_VARS" --set-secrets "$SECRETS" \
    --command "$2" --args "$3" --task-timeout "$4" --max-retries 0 --memory 1Gi --cpu 1
}

jobs() {
  # Chained artisan calls go through sh so one job runs them in order (no commas: --args splits on them).
  job "${SERVICE}-init" sh "-c,php artisan migrate --force && php artisan db:seed --force && php artisan copilot:index" 900s
  job "${SERVICE}-migrate" php "artisan,migrate,--force" 600s
  job "${SERVICE}-reset" php "artisan,demo:reset,--force" 900s
  job "${SERVICE}-prune" php "artisan,copilot:prune" 300s
  job "${SERVICE}-reindex" php "artisan,copilot:index,--changed" 900s
}

init() {
  gcloud run jobs execute "${SERVICE}-init" --region "$REGION" --project "$PROJECT_ID" --wait
}

deploy() {
  gcloud run deploy "$SERVICE" --image "$IMAGE" --region "$REGION" --project "$PROJECT_ID" \
    --service-account "$RUN_SA" --allow-unauthenticated --port 8080 \
    --min-instances 0 --max-instances 2 --concurrency 40 --memory 512Mi --cpu 1 --cpu-boost \
    --set-env-vars "$ENV_VARS" --set-secrets "$SECRETS"
  echo "live: ${APP_URL}"
}

ci() {
  # GitHub Actions signs in through Workload Identity Federation: no key file, and only
  # workflows of $GITHUB_REPO on main can impersonate the deployer account.
  local number repo_id pool provider
  number="$(project_number)"
  repo_id="$(curl -fsS "https://api.github.com/repos/${GITHUB_REPO}" | sed -n 's/^  "id": \([0-9]*\),$/\1/p')"
  [ -n "$repo_id" ] || die "could not read the GitHub repository id of ${GITHUB_REPO}"
  pool="projects/${number}/locations/global/workloadIdentityPools/${WIF_POOL}"

  gcloud services enable iamcredentials.googleapis.com sts.googleapis.com --project "$PROJECT_ID"
  gcloud iam workload-identity-pools describe "$WIF_POOL" --location global --project "$PROJECT_ID" >/dev/null 2>&1 \
    || gcloud iam workload-identity-pools create "$WIF_POOL" --location global --project "$PROJECT_ID" \
         --display-name "GitHub Actions"
  provider=(--location global --workload-identity-pool "$WIF_POOL" --project "$PROJECT_ID"
    --issuer-uri https://token.actions.githubusercontent.com
    --attribute-mapping "google.subject=assertion.sub,attribute.repository_id=assertion.repository_id,attribute.ref=assertion.ref"
    --attribute-condition "assertion.repository_id=='${repo_id}' && assertion.ref=='refs/heads/main'")
  if gcloud iam workload-identity-pools providers describe "$WIF_PROVIDER" --location global \
       --workload-identity-pool "$WIF_POOL" --project "$PROJECT_ID" >/dev/null 2>&1; then
    gcloud iam workload-identity-pools providers update-oidc "$WIF_PROVIDER" "${provider[@]}"
  else
    gcloud iam workload-identity-pools providers create-oidc "$WIF_PROVIDER" "${provider[@]}"
  fi

  gcloud iam service-accounts describe "$DEPLOY_SA" --project "$PROJECT_ID" >/dev/null 2>&1 \
    || gcloud iam service-accounts create "${SERVICE}-deployer" --project "$PROJECT_ID"
  for role in roles/run.admin roles/cloudbuild.builds.editor roles/serviceusage.serviceUsageConsumer roles/logging.viewer; do
    bind "$DEPLOY_SA" "$role"
  done
  # Upload build sources to the regional Cloud Build bucket; read build logs to stream them.
  gcloud storage buckets add-iam-policy-binding "gs://${PROJECT_ID}_${REGION}_cloudbuild" \
    --member "serviceAccount:${DEPLOY_SA}" --role roles/storage.admin --project "$PROJECT_ID" >/dev/null
  gcloud storage buckets add-iam-policy-binding "gs://${number}-${REGION}-cloudbuild-logs" \
    --member "serviceAccount:${DEPLOY_SA}" --role roles/storage.objectViewer --project "$PROJECT_ID" >/dev/null
  # Act as the runtime and build accounts.
  for sa in "$RUN_SA" "$BUILD_SA"; do
    gcloud iam service-accounts add-iam-policy-binding "$sa" --project "$PROJECT_ID" \
      --member "serviceAccount:${DEPLOY_SA}" --role roles/iam.serviceAccountUser >/dev/null
  done
  # Let the repository's workflows impersonate the deployer.
  gcloud iam service-accounts add-iam-policy-binding "$DEPLOY_SA" --project "$PROJECT_ID" \
    --member "principalSet://iam.googleapis.com/${pool}/attribute.repository_id/${repo_id}" \
    --role roles/iam.workloadIdentityUser >/dev/null

  echo "workload_identity_provider: ${pool}/providers/${WIF_PROVIDER}"
  echo "service_account:            ${DEPLOY_SA}"
}

schedule_job() { # scheduler name, cron, job name
  local uri="https://run.googleapis.com/v2/projects/${PROJECT_ID}/locations/${REGION}/jobs/$3:run"
  local verb=create
  gcloud scheduler jobs describe "$1" --location "$REGION" --project "$PROJECT_ID" >/dev/null 2>&1 && verb=update
  gcloud scheduler jobs "$verb" http "$1" --location "$REGION" --project "$PROJECT_ID" \
    --schedule "$2" --time-zone "$TZ_SCHEDULE" --uri "$uri" --http-method POST \
    --oauth-service-account-email "$SCHED_SA"
}

schedule() {
  schedule_job "${SERVICE}-nightly-reset" "0 3 * * *" "${SERVICE}-reset"
  schedule_job "${SERVICE}-nightly-reindex" "15 3 * * *" "${SERVICE}-reindex"
  schedule_job "${SERVICE}-nightly-prune" "30 3 * * *" "${SERVICE}-prune"
}

case "${1:-}" in
  setup|secrets|build|jobs|init|deploy|schedule|ci) "$1" ;;
  *) sed -n '2,13p' "$0"; exit 1 ;;
esac
