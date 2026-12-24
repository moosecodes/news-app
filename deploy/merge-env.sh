#!/usr/bin/env bash
# Merges settings into the production .env, on the server.
#
# Run over SSH by deploy/ship-env.sh (from the Deploy and "Update production
# env" workflows), with the settings in a temporary file that it deletes:
#   ssh deploy@server "DEPLOY_PATH=/opt/news-app bash -s -- [--dry-run] [--restart] /tmp/tmp.X" < deploy/merge-env.sh
#
# Every KEY=value line in the incoming file replaces that key's line in .env,
# or is appended if .env does not have it. Keys not in the file are left
# alone. Comments and blank lines are ignored. Only key names are printed,
# never values.
#
# Protected keys (the database credentials MySQL was created with, APP_KEY,
# the ports and users compose uses) must match .env exactly: changing them
# here would take the site down, so that is refused; edit them by hand.
#
# .env is backed up first (the newest 10 backups are kept). With --restart,
# containers are recreated, caches cleared and the queue restarted; if the
# app then fails its health check, the backup is restored.
set -euo pipefail

DRY_RUN=0
RESTART=0
while [ $# -gt 1 ]; do
    case "$1" in
        --dry-run) DRY_RUN=1 ;;
        --restart) RESTART=1 ;;
        *) echo "Unknown option: $1" >&2; exit 2 ;;
    esac
    shift
done
INCOMING="${1:?usage: merge-env.sh [--dry-run] [--restart] <settings-file>}"
CLEAN=""
TMP=""
trap 'rm -f "$INCOMING" "$CLEAN" "$TMP"' EXIT

DEPLOY_PATH="${DEPLOY_PATH:-/opt/news-app}"
cd "$DEPLOY_PATH" || { echo "Cannot cd to $DEPLOY_PATH" >&2; exit 1; }
[ -f .env ] || { echo "No .env in $DEPLOY_PATH" >&2; exit 1; }

KEY_LINE='^[A-Za-z_][A-Za-z0-9_]*='
PROTECTED='^(APP_KEY|APP_PORT|APP_SSL_PORT|DB_[A-Z0-9_]+|WWWUSER|WWWGROUP)$'

log() { echo "==> $*"; }

# Windows line endings would end up inside the values.
CLEAN="$(umask 077 && mktemp)"
tr -d '\r' < "$INCOMING" > "$CLEAN"

# Validate everything before touching .env.
errors=0
keys=()
lineno=0
while IFS= read -r line || [ -n "$line" ]; do
    lineno=$((lineno + 1))
    [[ "$line" =~ ^[[:space:]]*(#.*)?$ ]] && continue
    if ! [[ "$line" =~ $KEY_LINE ]]; then
        echo "!!! Line $lineno is not KEY=value" >&2
        errors=$((errors + 1))
        continue
    fi
    key="${line%%=*}"
    if [[ "$key" =~ $PROTECTED ]] && [ "$(grep -m1 "^$key=" .env || true)" != "$line" ]; then
        echo "!!! $key is protected: change it in $DEPLOY_PATH/.env by hand" >&2
        errors=$((errors + 1))
        continue
    fi
    # Keep the first position of each key; a repeated key's last value wins.
    case " ${keys[*]:-} " in *" $key "*) ;; *) keys+=("$key") ;; esac
done < "$CLEAN"

[ "$errors" -eq 0 ] || { echo "!!! $errors problem(s) in the settings; .env was not changed" >&2; exit 1; }
[ "${#keys[@]}" -gt 0 ] || { echo "!!! No KEY=value lines in the settings; .env was not changed" >&2; exit 1; }

changes=0
for key in "${keys[@]}"; do
    new="$(grep "^$key=" "$CLEAN" | tail -n 1)"
    if ! grep -q "^$key=" .env; then
        echo "    added:     $key"
        changes=$((changes + 1))
    elif [ "$(grep -m1 "^$key=" .env)" != "$new" ]; then
        echo "    changed:   $key"
        changes=$((changes + 1))
    else
        echo "    unchanged: $key"
    fi
done

if [ "$DRY_RUN" -eq 1 ]; then
    log "Dry run: $changes change(s) would be made; .env was not changed"
    exit 0
fi
if [ "$changes" -eq 0 ]; then
    log ".env already has these settings; nothing to do"
    exit 0
fi

BACKUP=".env.bak-$(date +%Y%m%d%H%M%S)"
cp -p .env "$BACKUP"
log "Backed up .env to $BACKUP"

# Replace each key's first line in place, append the new keys, keep the rest.
TMP="$(mktemp .env.tmp.XXXXXX)"
awk '
    NR == FNR {
        if ($0 ~ /^[A-Za-z_][A-Za-z0-9_]*=/) {
            k = substr($0, 1, index($0, "=") - 1)
            if (!(k in val)) order[++n] = k
            val[k] = $0
        }
        next
    }
    $0 ~ /^[A-Za-z_][A-Za-z0-9_]*=/ {
        k = substr($0, 1, index($0, "=") - 1)
        if ((k in val) && !(k in done)) { print val[k]; done[k] = 1; next }
    }
    { print }
    END { for (i = 1; i <= n; i++) if (!(order[i] in done)) print val[order[i]] }
' "$CLEAN" .env > "$TMP"
chmod --reference=.env "$TMP"
mv "$TMP" .env
TMP=""
log "Updated .env ($changes change(s))"

# Keep the newest 10 backups (the timestamped names sort by date).
find . -maxdepth 1 -name '.env.bak-*' | sort -r | tail -n +11 | xargs -r rm -f --

[ "$RESTART" -eq 1 ] || exit 0

SAIL=./vendor/bin/sail
APP_PORT="$(grep -E '^APP_PORT=' .env | cut -d= -f2 || true)"
APP_PORT="${APP_PORT:-8130}"

apply() {
    # The containers get .env when they're created, so `up -d` recreates the
    # ones whose settings changed.
    if [ -s .deployed-release ]; then
        # The image-based setup (deploy/remote-deploy.sh): restart the live release.
        NEWS_RELEASE="$(cat .deployed-release)" \
            docker compose --project-directory . -f deploy/compose.production.yaml up -d </dev/null &&
            NEWS_RELEASE="$(cat .deployed-release)" \
                docker compose --project-directory . -f deploy/compose.production.yaml \
                exec -T app php artisan cache:clear </dev/null
    else
        # The older Sail setup.
        $SAIL up -d && $SAIL artisan optimize:clear && $SAIL artisan queue:restart
    fi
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

log "Applying the new settings"
if apply && healthy; then
    exit 0
fi

echo "!!! The app is not healthy with the new .env; restoring $BACKUP" >&2
cp -p "$BACKUP" .env
if apply && healthy; then
    echo "!!! Restored the previous .env" >&2
else
    echo "!!! RESTORE FAILED: the app may be down, check the server" >&2
fi
exit 1
