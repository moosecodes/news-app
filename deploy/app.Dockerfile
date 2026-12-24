# syntax=docker/dockerfile:1
#
# The production image of the Laravel app, built by GitHub Actions
# (.github/workflows/deploy.yml) from the repo root:
#
#   docker build -f deploy/app.Dockerfile -t news-app .
#
# The same image runs the web app (FrankenPHP on :8080) and the scheduler
# (php artisan schedule:work); see deploy/compose.production.yaml.
# Nothing is installed or built on the server.

# ---------------------------------------------------------------- PHP runtime
FROM dunglas/frankenphp:1-php8.2-bookworm AS php
RUN install-php-extensions pdo_mysql bcmath intl zip pcntl gd opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY deploy/php.ini "$PHP_INI_DIR/conf.d/zz-news-app.ini"
WORKDIR /app

# ------------------------------------------------------- PHP dependencies
FROM php AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/root/.composer/cache \
    composer install --no-dev --no-interaction --prefer-dist --no-progress \
        --no-scripts --no-autoloader
COPY . .
# Runs package:discover, so the package manifest has no dev packages (no Debugbar).
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && composer check-platform-reqs --no-dev

# ------------------------------------------------------------- Frontend
FROM node:20-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
# app.js imports Ziggy from vendor/, and Tailwind scans the Jetstream and
# pagination views there for class names.
COPY --from=vendor /app/vendor ./vendor
# Only the browser build: nothing runs the Inertia SSR server.
RUN npx vite build

# ---------------------------------------------------------------- The app
FROM php
ENV SERVER_NAME=:8080 \
    APP_ENV=production
COPY --from=vendor --chown=root:root /app /app
COPY --from=assets --chown=root:root /app/public/build /app/public/build
# The code stays root-owned and read-only to the app. Only storage/ (a volume
# in production) and bootstrap/cache are writable. FrankenPHP listens on 8080,
# so it needs no capability to bind a low port: drop it, which also lets the
# container run with no-new-privileges.
RUN mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache /data/caddy /config/caddy \
    && setcap -r /usr/local/bin/frankenphp
USER www-data
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=10s --start-period=20s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/") === false ? 1 : 0);'
