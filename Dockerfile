# syntax=docker/dockerfile:1
# Production image for Google Cloud Run (nginx + PHP-FPM, port 8080, non-root).
# Build:  docker build -t support-copilot .
# Run:    docker run --rm -p 8080:8080 --env-file .env.docker support-copilot

ARG PHP_IMAGE=serversideup/php:8.4-fpm-nginx

# --- base: PHP runtime with the extensions Lunar and the copilot need ---
FROM ${PHP_IMAGE} AS base
USER root
RUN install-php-extensions intl bcmath gd zip exif pdo_pgsql
USER www-data
WORKDIR /var/www/html

# --- vendor: production Composer dependencies ---
FROM base AS vendor
COPY --chown=www-data:www-data composer.json composer.lock ./
COPY --chown=www-data:www-data packages ./packages
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# --- assets: Vite build (Tailwind scans app/, resources/ and some vendor views) ---
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor
RUN npm run build

# --- app: final image ---
FROM base AS app
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    QUEUE_CONNECTION=sync \
    TRUSTED_PROXIES=* \
    PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=false \
    AUTORUN_LARAVEL_STORAGE_LINK=true

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction
