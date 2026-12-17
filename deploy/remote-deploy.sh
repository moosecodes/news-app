#!/usr/bin/env bash
# Deploys a tag of news-app on the production server, with rollback.
#
# Run by .github/workflows/deploy.yml over SSH:
#   ssh deploy@server "DEPLOY_PATH=/opt/news-app bash -s -- v1.2.3" < deploy/remote-deploy.sh
#
# Steps: check out the tag, install dependencies, build the frontend, run
# migrations, clear caches, restart the queue, then health-check the app on
# 127.0.0.1. If any step or the health check fails, the previous version is
# checked out and rebuilt, and the script exits non-zero.
#
# Database migrations are not rolled back: keep them backwards compatible.
set -uo pipefail

TAG="${1:?usage: remote-deploy.sh <tag>}"
DEPLOY_PATH="${DEPLOY_PATH:-/opt/news-app}"
cd "$DEPLOY_PATH" || { echo "Cannot cd to $DEPLOY_PATH"; exit 1; }

SAIL=./vendor/bin/sail
APP_PORT="$(grep -E '^APP_PORT=' .env | cut -d= -f2)"
APP_PORT="${APP_PORT:-8130}"

log() { echo "==> $*"; }

build() {
    local ref="$1"
    log "Checking out $ref"
    git checkout --force --quiet "$ref" || return 1
    if [ -f ml/Dockerfile ]; then
        # Docker's layer cache makes this quick when ml/ has not changed.
        log "Building the ML service image"
        $SAIL build ml || return 1
    fi
    log "Starting containers"
    $SAIL up -d || return 1
    log "Installing PHP dependencies"
    $SAIL composer install --no-interaction --prefer-dist --optimize-autoloader --no-progress || return 1
    log "Installing JS dependencies and building frontend"
    $SAIL npm ci --no-audit --no-fund || return 1
    $SAIL npm run build || return 1
}

finish() {
    # Config is never cached: the controllers read API keys with env(),
    # which returns null once config is cached.
    $SAIL artisan optimize:clear || return 1
    $SAIL artisan queue:restart || return 1
}

healthy() {
    log "Health check on 127.0.0.1:$APP_PORT"
    for _ in $(seq 1 10); do
        if curl -fsS -o /dev/null --max-time 10 "http://127.0.0.1:$APP_PORT/"; then
            log "Healthy"
            return 0
        fi
        sleep 3
    done
    return 1
}

PREVIOUS="$(git rev-parse HEAD)"
log "Currently deployed: $(git describe --tags --always "$PREVIOUS")"

git fetch --tags --force --quiet origin || { echo "git fetch failed"; exit 1; }
git rev-parse --verify --quiet "refs/tags/$TAG" >/dev/null || { echo "Tag $TAG not found"; exit 1; }

if build "$TAG" \
    && { log "Running migrations"; $SAIL artisan migrate --force; } \
    && finish \
    && healthy; then
    log "Deployed $TAG"
    # The site works without the ML service (search falls back to keywords),
    # so its state is reported but does not fail the deploy.
    if [ -f ml/Dockerfile ]; then
        $SAIL exec -T ml python -c "import urllib.request; print(urllib.request.urlopen('http://127.0.0.1:8000/health', timeout=60).read().decode())" \
            || echo "!!! ML service is not healthy yet; check: sail logs ml" >&2
    fi
    exit 0
fi

echo "!!! Deploy of $TAG failed, rolling back to $(git describe --tags --always "$PREVIOUS")" >&2
if build "$PREVIOUS" && finish && healthy; then
    echo "!!! Rolled back to previous version" >&2
else
    echo "!!! ROLLBACK FAILED: the app may be down, check the server" >&2
fi
exit 1
