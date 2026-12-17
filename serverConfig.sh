#!/usr/bin/env bash
# One-time setup of news-app on the shared production droplet.
#
# Matches how news.moosecodes.net was set up on yesterbox-prod-01:
#   - every app lives in /opt/<app>, owned by the `deploy` user
#   - Docker CE + the compose plugin are already installed and shared by the
#     other apps (do NOT install Ubuntu's docker.io: it removes Docker CE)
#   - the edge Caddy container owns ports 80/443 and imports one site file per
#     app from /opt/caddy-sites; each app listens on its own 127.0.0.1 port
#   - private repos are cloned with a per-repo read-only GitHub deploy key
#   - the host's PHP is too new for this app, so PHP/Node run in containers
#
# Run on the server as the deploy user, from anywhere:
#   bash serverConfig.sh
# API keys are prompted for, or can be passed as environment variables
# (NEWSAPI_ORG_KEY, NEWSDATA_API_KEY, WEATHER_API_URL, WEATHER_API_KEY).
#
# Safe to re-run: each step is skipped if already done. An existing .env is
# never overwritten.
#
# After this, deploys happen automatically when a v* tag is pushed (see
# .github/workflows/deploy.yml); this script is only for a fresh server.
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/news-app}"
DOMAIN="${DOMAIN:-news.moosecodes.net}"
APP_PORT="${APP_PORT:-8130}"             # next free 127.0.0.1 port on the droplet
GITHUB_REPO="${GITHUB_REPO:-moosecodes/news-app}"
SSH_ALIAS="${SSH_ALIAS:-github-news-app}"
DEPLOY_KEY="${DEPLOY_KEY:-$HOME/.ssh/news_app_github_deploy}"
CADDY_SITES="${CADDY_SITES:-/opt/caddy-sites}"
CADDY_CONTAINER="${CADDY_CONTAINER:-edge-caddy-1}"
CADDYFILE="${CADDYFILE:-/etc/caddy/Caddyfile}"  # path inside the Caddy container

step() { printf '\n==> %s\n' "$*"; }
skip() { printf '    already done: %s\n' "$*"; }
die() { printf '\n!!! %s\n' "$*" >&2; exit 1; }

# Set KEY=VALUE in .env, replacing any existing line (works for any value).
set_env() {
    local key="$1" value="$2" tmp
    tmp="$(mktemp)"
    grep -v "^${key}=" .env > "$tmp" || true
    printf '%s=%s\n' "$key" "$value" >> "$tmp"
    cat "$tmp" > .env
    rm -f "$tmp"
}

# Ask for a value unless it is already in the environment.
ask() {
    local name="$1" prompt="$2" secret="${3:-}" value="${!1:-}"
    if [ -z "$value" ]; then
        if [ -n "$secret" ]; then
            read -rsp "    $prompt: " value; echo
        else
            read -rp "    $prompt: " value
        fi
    fi
    printf -v "$name" '%s' "$value"
}

# --------------------------------------------------------------------------
step "Checking prerequisites"
[ "$(id -u)" -ne 0 ] || die "Run as the deploy user, not root."
docker info >/dev/null 2>&1 || die "This user can't run Docker. Add it to the docker group (sudo usermod -aG docker \$USER) and log in again."
docker compose version >/dev/null 2>&1 || die "The Docker Compose plugin is missing."
grep -qx "$CADDY_CONTAINER" <<<"$(docker ps --format '{{.Names}}')" \
    || die "Caddy container '$CADDY_CONTAINER' is not running. The edge proxy (/opt/edge) must be up first."
[ -d "$CADDY_SITES" ] && [ -w "$CADDY_SITES" ] || die "$CADDY_SITES is missing or not writable by $(whoami)."
if grep -q "127.0.0.1:${APP_PORT} " <<<"$(ss -ltn)"; then
    grep -q "news-app.*127.0.0.1:${APP_PORT}->" <<<"$(docker ps --format '{{.Names}} {{.Ports}}')" \
        || die "Port ${APP_PORT} is already used by another app. Pick a free one with APP_PORT=..."
fi
DOMAIN_IP="$(getent ahostsv4 "$DOMAIN" | awk 'NR==1{print $1}')"
if [ -z "$DOMAIN_IP" ] || ! grep -qw "inet ${DOMAIN_IP}" <<<"$(ip -4 -o addr show)"; then
    echo "    warning: $DOMAIN resolves to '${DOMAIN_IP:-nothing}', which is not this server."
    echo "    Caddy can't get an HTTPS certificate until DNS points here."
fi
echo "    ok"

# --------------------------------------------------------------------------
step "GitHub deploy key ($SSH_ALIAS)"
mkdir -p "$HOME/.ssh" && chmod 700 "$HOME/.ssh"
if [ ! -f "$DEPLOY_KEY" ]; then
    ssh-keygen -q -t ed25519 -N "" -C "news-app deploy key" -f "$DEPLOY_KEY"
else
    skip "key $DEPLOY_KEY exists"
fi
if ! grep -q "^Host ${SSH_ALIAS}\$" "$HOME/.ssh/config" 2>/dev/null; then
    cat >> "$HOME/.ssh/config" <<EOF

Host ${SSH_ALIAS}
    HostName github.com
    User git
    IdentityFile ${DEPLOY_KEY}
    IdentitiesOnly yes
EOF
    chmod 600 "$HOME/.ssh/config"
else
    skip "ssh config has Host ${SSH_ALIAS}"
fi
# ssh -T to GitHub always exits 1, so check its message rather than its status.
github_accepts_key() {
    grep -q "successfully authenticated" \
        <<<"$(ssh -T -o BatchMode=yes -o StrictHostKeyChecking=accept-new "git@${SSH_ALIAS}" 2>&1 || true)"
}
until github_accepts_key; do
    echo
    echo "    GitHub doesn't accept the deploy key yet. Add this public key at"
    echo "    https://github.com/${GITHUB_REPO}/settings/keys (read-only, no write access):"
    echo
    cat "${DEPLOY_KEY}.pub"
    echo
    read -rp "    Press Enter once it's added... "
done
echo "    GitHub accepts the deploy key"

# --------------------------------------------------------------------------
step "Code in $APP_DIR"
if [ ! -d "$APP_DIR" ]; then
    sudo mkdir -p "$APP_DIR"
    sudo chown "$(id -un):$(id -gn)" "$APP_DIR"
fi
if [ ! -d "$APP_DIR/.git" ]; then
    [ -z "$(ls -A "$APP_DIR")" ] || die "$APP_DIR exists and is not empty, but is not a git checkout."
    git clone "git@${SSH_ALIAS}:${GITHUB_REPO}.git" "$APP_DIR"
else
    skip "repository already cloned"
    git -C "$APP_DIR" remote set-url origin "git@${SSH_ALIAS}:${GITHUB_REPO}.git"
fi
cd "$APP_DIR"

# --------------------------------------------------------------------------
step "PHP dependencies (Composer in a PHP 8.2 container)"
if [ ! -x vendor/bin/sail ]; then
    docker run --rm -u "$(id -u):$(id -g)" -v "$APP_DIR:/var/www/html" -w /var/www/html \
        -e COMPOSER_HOME=/tmp/composer \
        laravelsail/php82-composer:latest \
        composer install --no-interaction --prefer-dist --ignore-platform-reqs
else
    skip "vendor/ installed (deploys keep it up to date)"
fi

# --------------------------------------------------------------------------
step "Settings (.env)"
if [ ! -f .env ]; then
    cp .env.example .env
    set_env APP_NAME '"Moosecodes News"'
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "https://${DOMAIN}"
    set_env LOG_LEVEL warning
    set_env APP_SERVICE moosenews.test
    set_env APP_PORT "$APP_PORT"
    set_env SAIL_FILES docker-compose.yml:docker-compose.prod.yml
    set_env DB_HOST mysql
    set_env DB_USERNAME sail
    set_env DB_PASSWORD "$(openssl rand -hex 24)"
    set_env REDIS_HOST redis

    echo "    API keys (input is hidden for keys):"
    ask NEWSAPI_ORG_KEY "newsapi.org API key" secret
    ask NEWSDATA_API_KEY "newsdata.io API key" secret
    ask WEATHER_API_URL "Weather API URL (e.g. https://api.weatherapi.com/v1/current.json)"
    ask WEATHER_API_KEY "Weather API key" secret
    set_env NEWSAPI_ORG_KEY "$NEWSAPI_ORG_KEY"
    set_env NEWSDATA_API_KEY "$NEWSDATA_API_KEY"
    set_env WEATHER_API_URL "$WEATHER_API_URL"
    set_env WEATHER_API_KEY "$WEATHER_API_KEY"
    chmod 600 .env
else
    skip ".env exists (left untouched)"
fi

# --------------------------------------------------------------------------
SAIL=./vendor/bin/sail

step "Starting containers (app, MySQL, Redis, scheduler)"
$SAIL up -d

if ! grep -q '^APP_KEY=base64:' .env; then
    $SAIL artisan key:generate --force
else
    skip "APP_KEY set"
fi

step "Building the frontend"
$SAIL npm ci --no-audit --no-fund
$SAIL npm run build

step "Database migrations"
for attempt in $(seq 1 12); do
    if $SAIL artisan migrate --force; then
        break
    fi
    [ "$attempt" -lt 12 ] || die "Migrations failed. MySQL may not have started: check '$SAIL logs mysql'."
    echo "    MySQL is still starting, retrying in 5s..."
    sleep 5
done
$SAIL artisan optimize:clear

step "Health check on 127.0.0.1:${APP_PORT}"
for _ in $(seq 1 10); do
    curl -fsS -o /dev/null --max-time 10 "http://127.0.0.1:${APP_PORT}/" && break
    sleep 3
done
curl -fsS -o /dev/null --max-time 10 "http://127.0.0.1:${APP_PORT}/" || die "The app is not answering on 127.0.0.1:${APP_PORT}."
echo "    ok"

# --------------------------------------------------------------------------
step "Caddy site ${CADDY_SITES}/news-app.caddy"
SITE_FILE="${CADDY_SITES}/news-app.caddy"
if [ ! -f "$SITE_FILE" ]; then
    if grep -lq "^${DOMAIN} " "$CADDY_SITES"/*.caddy 2>/dev/null; then
        die "Another Caddy site already serves ${DOMAIN}."
    fi
    cat > "$SITE_FILE" <<EOF
# news-app (Laravel/Sail), published on 127.0.0.1:${APP_PORT} by docker-compose.prod.yml
${DOMAIN} {
    encode zstd gzip

    header {
        Strict-Transport-Security "max-age=31536000"
        -Server
    }

    reverse_proxy 127.0.0.1:${APP_PORT}
}
EOF
    if ! docker exec "$CADDY_CONTAINER" caddy validate --config "$CADDYFILE" --adapter caddyfile >/dev/null 2>&1; then
        rm -f "$SITE_FILE"
        die "Caddy rejected the new site; removed it again so the other sites are unaffected."
    fi
    docker exec "$CADDY_CONTAINER" caddy reload --config "$CADDYFILE" --adapter caddyfile
else
    skip "site file exists"
fi

step "Public check https://${DOMAIN}"
for _ in $(seq 1 10); do
    if curl -fsS -o /dev/null --max-time 15 "https://${DOMAIN}/"; then
        echo "    https://${DOMAIN} is up"
        break
    fi
    sleep 5
done

# --------------------------------------------------------------------------
cat <<EOF

Done. Optional next steps:
  - Load headlines now instead of waiting for the 06:00/18:00 schedule:
      cd ${APP_DIR} && ./vendor/bin/sail artisan news:fetch
  - Automatic deploys on v* tags need these GitHub Actions secrets
    (https://github.com/${GITHUB_REPO}/settings/secrets/actions) and a
    "production" environment:
      DEPLOY_HOST          this server's address
      DEPLOY_USER          $(id -un)
      DEPLOY_SSH_KEY       a private key whose public half is in ~/.ssh/authorized_keys
      DEPLOY_KNOWN_HOSTS   output of: ssh-keyscan <this server's address>
EOF
