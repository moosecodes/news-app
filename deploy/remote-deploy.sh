#!/usr/bin/env bash
# Deploys a release of news-app on the production server, with rollback.
#
# Run by .github/workflows/deploy.yml over SSH, as the deploy user (no sudo):
#
#   { printf 'GHCR_USER=%q\nGHCR_TOKEN=%q\n' "$user" "$token"; cat deploy/remote-deploy.sh; } |
#     ssh deploy@server "DEPLOY_PATH=/opt/news-app bash -s -- v1.2.3"
#
# GitHub Actions has already built the app and ML images and pushed them to
# ghcr.io as news-app:<tag> and news-app-ml:<tag>. Nothing is built here, so a
# build can't take memory from the live site. The pull token arrives on stdin
# (never on a command line), is used from a throwaway Docker config, and is
# deleted with it.
#
# 1. Pulls both images. If that fails, nothing has changed.
# 2. Checks out the tag, for deploy/compose.production.yaml.
# 3. Starts MySQL and Redis, runs migrations, clears compiled views, then starts
#    the app, scheduler and ML service from the new images.
# 4. Health-checks the app on 127.0.0.1:$APP_PORT. If any step fails, the
#    previous release is started again (including the older Sail setup, for
#    the first deploy after the switch) and the script exits non-zero.
#
# Database migrations are not rolled back: keep them backwards compatible.
#
# Everything is inside main(), so bash has read the whole script before
# anything runs and no command can swallow the rest of it from stdin.
set -euo pipefail

main() {
    TAG="${1:?usage: remote-deploy.sh <tag>}"
    [[ "$TAG" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "'$TAG' is not a vX.Y.Z tag. Nothing was changed."; exit 1; }
    DEPLOY_PATH="${DEPLOY_PATH:-/opt/news-app}"
    REGISTRY="${NEWS_REGISTRY:-ghcr.io/moosecodes}"
    COMPOSE_FILE=deploy/compose.production.yaml
    STATE=.deployed-release   # the tag that is live, once deployed by this script
    cd "$DEPLOY_PATH" || { echo "Cannot cd to $DEPLOY_PATH"; exit 1; }
    [ -f .env ] || { echo "$DEPLOY_PATH/.env is missing (deploy/push-env.sh). Nothing was changed."; exit 1; }

    exec 9>"$DEPLOY_PATH/.deploy.lock"
    flock -n 9 || { echo "Another deploy is running. Nothing was changed."; exit 1; }

    APP_PORT="$(sed -n 's/^APP_PORT=//p' .env | tail -1)"
    APP_PORT="${APP_PORT:-8130}"

    # The release to go back to: a tag from this script, or the Sail checkout
    # that was live before it.
    if [ -s "$STATE" ]; then
        PREVIOUS="$(cat "$STATE")"
    else
        PREVIOUS="sail:$(git rev-parse HEAD)"
    fi
    log "Live now: $PREVIOUS. Deploying $TAG"

    log "Pulling the images GitHub Actions built"
    if ! pull_images "$TAG"; then
        echo "Couldn't pull the $TAG images. Has the Deploy workflow built them? Nothing was changed."
        exit 1
    fi

    log "Checking out $TAG"
    git fetch --tags --force --quiet origin </dev/null
    git checkout --force --quiet "refs/tags/$TAG"

    if start_release "$TAG" migrate && healthy; then
        printf '%s\n' "$TAG" > "$STATE"
        prune "$TAG" "$PREVIOUS"
        log "Deployed $TAG"
        report_ml
        exit 0
    fi

    rollback
}

log() { printf '==> %s\n' "$*"; }

compose() {
    local release="$1"; shift
    NEWS_RELEASE="$release" NEWS_REGISTRY="$REGISTRY" \
        docker compose --project-directory "$DEPLOY_PATH" -f "$DEPLOY_PATH/$COMPOSE_FILE" "$@" </dev/null
}

pull_images() {
    local tag="$1" config status=0
    config="$(mktemp -d)"
    if [ -n "${GHCR_TOKEN:-}" ]; then
        printf '%s' "$GHCR_TOKEN" |
            DOCKER_CONFIG="$config" docker login ghcr.io -u "${GHCR_USER:-github-actions}" --password-stdin >/dev/null ||
            status=1
    fi
    if [ "$status" -eq 0 ]; then
        for image in news-app news-app-ml; do
            DOCKER_CONFIG="$config" docker pull --quiet "$REGISTRY/$image:$tag" </dev/null || { status=1; break; }
        done
    fi
    rm -rf "$config"
    return "$status"
}

# start_release <tag> [migrate]
start_release() {
    local release="$1"
    log "Starting MySQL and Redis"
    compose "$release" up -d --wait mysql redis || return 1
    if [ "${2:-}" = migrate ]; then
        log "Running migrations"
        compose "$release" run --rm --no-deps -T app php artisan migrate --force || return 1
    fi
    # storage/ is a volume shared across releases: drop views compiled from older code.
    compose "$release" run --rm --no-deps -T app php artisan view:clear || return 1
    log "Starting the app, scheduler and ML service from $release"
    compose "$release" up -d --remove-orphans || return 1
}

healthy() {
    log "Health check on 127.0.0.1:$APP_PORT"
    for _ in $(seq 1 20); do
        if curl -fsS -o /dev/null --max-time 10 "http://127.0.0.1:$APP_PORT/"; then
            log "Healthy"
            return 0
        fi
        sleep 3
    done
    return 1
}

rollback() {
    echo "!!! Deploy of $TAG failed. Recent app logs:" >&2
    compose "$TAG" logs --tail 40 app >&2 || true
    echo "!!! Rolling back to $PREVIOUS" >&2
    local ok=1
    if [[ "$PREVIOUS" == sail:* ]]; then
        # The Sail setup this pipeline replaced: the code and its built vendor/
        # and public/build are still in this checkout.
        git checkout --force --quiet "${PREVIOUS#sail:}" &&
            ./vendor/bin/sail up -d --remove-orphans </dev/null &&
            ./vendor/bin/sail artisan optimize:clear </dev/null &&
            healthy && ok=0
    else
        git checkout --force --quiet "refs/tags/$PREVIOUS" &&
            start_release "$PREVIOUS" &&
            healthy && ok=0
    fi
    if [ "$ok" -eq 0 ]; then
        echo "!!! Rolled back to $PREVIOUS" >&2
    else
        echo "!!! ROLLBACK FAILED: the site may be down, check the server" >&2
    fi
    exit 1
}

# Keep the images of the live release and the one before it; remove older ones.
prune() {
    local keep1="$1" keep2="$2"
    docker images --format '{{.Repository}}:{{.Tag}}' |
        { grep -E "^$REGISTRY/news-app(-ml)?:" || true; } |
        while read -r image; do
            case "${image##*:}" in "$keep1" | "$keep2") ;; *) docker rmi "$image" >/dev/null 2>&1 || true ;; esac
        done
    docker image prune -f >/dev/null || true
}

# The site works without the ML service (search falls back to keywords), so
# its state is reported but doesn't fail the deploy.
report_ml() {
    if ! compose "$TAG" exec -T ml python -c \
        "import urllib.request; print(urllib.request.urlopen('http://127.0.0.1:8000/health', timeout=60).read().decode())"; then
        echo "!!! ML service is not healthy yet; check: docker logs news-app-ml-1" >&2
    fi
}

main "$@"
