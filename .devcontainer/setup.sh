#!/usr/bin/env bash
# One-time setup of the demo in GitHub Codespaces (or any devcontainer host).
set -euo pipefail

cd "$(dirname "$0")/.."

[ -f .env ] || cp .env.example .env

set_env() {
    if grep -q "^$1=" .env; then
        sed -i "s#^$1=.*#$1=$2#" .env
    else
        echo "$1=$2" >> .env
    fi
}

# Codespaces serves port 80 on https://<codespace>-80.<domain> behind a TLS proxy.
if [ -n "${CODESPACE_NAME:-}" ]; then
    set_env APP_URL "https://${CODESPACE_NAME}-80.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"
    set_env TRUSTED_PROXIES '*'
fi

# Optional Codespaces secret: enables the model and embeddings.
if [ -n "${GEMINI_API_KEY:-}" ]; then
    set_env GEMINI_API_KEY "${GEMINI_API_KEY}"
fi

echo "Installing Composer dependencies…"
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd)":/app -w /app composer:2 \
    install --no-interaction --prefer-dist --ignore-platform-reqs

./vendor/bin/sail up -d

grep -q '^APP_KEY=base64' .env || ./vendor/bin/sail artisan key:generate --force

echo "Waiting for PostgreSQL…"
for _ in $(seq 1 30); do
    docker compose exec -T pgsql pg_isready -q -U sail && break
    sleep 2
done

echo "Building storefront assets…"
./vendor/bin/sail npm ci --no-audit --no-fund
./vendor/bin/sail npm run build

echo "Seeding the demo shop and building the search index…"
./vendor/bin/sail artisan migrate --force --seed
./vendor/bin/sail artisan copilot:index
./vendor/bin/sail artisan copilot:doctor || true

cat <<'EOF'

Support-Copilot is ready: open the "Demo shop" port (80) from the Ports tab.
Try the questions from README.md → "Try it".
Admin panel: ./vendor/bin/sail artisan lunar:create-admin, then /lunar.
EOF
