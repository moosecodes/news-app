#!/usr/bin/env bash
# Sends the PRODUCTION_ENV secret (your news.env) to the server and merges it
# into the production .env with deploy/merge-env.sh. Runs in GitHub Actions,
# after the SSH key is installed at ~/.ssh/deploy_key.
#
#   PRODUCTION_ENV=... DEPLOY_USER=... DEPLOY_HOST=... DEPLOY_PATH=... \
#     deploy/ship-env.sh [--dry-run] [--restart]
#
# The settings travel over SSH stdin into a private temporary file (never on
# a command line, where other users could see them in the process list).
set -euo pipefail

: "${PRODUCTION_ENV:?PRODUCTION_ENV is empty}"
: "${DEPLOY_USER:?}" "${DEPLOY_HOST:?}"
DEPLOY_PATH="${DEPLOY_PATH:-/opt/news-app}"

for opt in "$@"; do
    case "$opt" in
        --dry-run | --restart) ;;
        *) echo "Unknown option: $opt" >&2; exit 2 ;;
    esac
done

remote() {
    ssh -i ~/.ssh/deploy_key -o StrictHostKeyChecking=yes -o ServerAliveInterval=30 \
        "$DEPLOY_USER@$DEPLOY_HOST" "$@"
}

# shellcheck disable=SC2016  # expanded on the server
incoming="$(printf '%s\n' "$PRODUCTION_ENV" | remote 'umask 077 && f="$(mktemp)" && cat > "$f" && echo "$f"')"
[[ "$incoming" =~ ^/tmp/tmp\.[A-Za-z0-9]+$ ]] || { echo "Unexpected temporary file name from the server" >&2; exit 1; }

remote "DEPLOY_PATH='$DEPLOY_PATH' bash -s -- $* '$incoming'" < deploy/merge-env.sh
