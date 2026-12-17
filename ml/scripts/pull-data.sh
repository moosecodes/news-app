#!/usr/bin/env bash
# Downloads the production article snapshot to ml/data/articles.jsonl.
#   ml/scripts/pull-data.sh <ssh-host> [app-path]
# The snapshot stays local (ml/data/ is gitignored): the text belongs to the publishers.
set -euo pipefail

HOST="${1:?usage: pull-data.sh <ssh-host> [app-path]}"
APP_PATH="${2:-/opt/news-app}"
OUT="$(cd "$(dirname "$0")/.." && pwd)/data/articles.jsonl"

mkdir -p "$(dirname "$OUT")"
# shellcheck disable=SC2029 # APP_PATH is meant to expand locally.
ssh "$HOST" "cd '$APP_PATH' && ./vendor/bin/sail artisan ml:export" 2>/dev/null > "$OUT.tmp"
mv "$OUT.tmp" "$OUT"
echo "$(wc -l < "$OUT" | tr -d ' ') articles -> $OUT"
