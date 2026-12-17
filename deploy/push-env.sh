#!/usr/bin/env bash
# Uploads news.env as the PRODUCTION_ENV GitHub secret and applies it to the
# production .env through the "Update production env" workflow.
#
#   deploy/push-env.sh            upload, apply, restart, wait for the result
#   deploy/push-env.sh --dry-run  upload, then list which keys would change
#   deploy/push-env.sh --no-wait  do not wait for the workflow to finish
#
# news.env is gitignored and must stay that way: the repository is public.
# Needs the GitHub CLI (gh), logged in with access to this repository.
set -euo pipefail

cd "$(dirname "$0")/.."
FILE=news.env
DRY_RUN=false
WAIT=1
for opt in "$@"; do
    case "$opt" in
        --dry-run) DRY_RUN=true ;;
        --no-wait) WAIT=0 ;;
        *) echo "Unknown option: $opt (use --dry-run or --no-wait)" >&2; exit 2 ;;
    esac
done

[ -f "$FILE" ] || { echo "No $FILE: copy news.env.example to $FILE and fill it in" >&2; exit 1; }

# Never let the file with your keys anywhere near git.
if git ls-files --error-unmatch "$FILE" >/dev/null 2>&1; then
    echo "!!! $FILE is tracked by git. Run: git rm --cached $FILE (and rotate any keys it held)" >&2
    exit 1
fi
git check-ignore -q "$FILE" || { echo "!!! $FILE is not gitignored; add it to .gitignore first" >&2; exit 1; }

# Same checks the server makes, so mistakes show up before anything is sent.
bad="$(tr -d '\r' < "$FILE" | grep -nvE '^[[:space:]]*(#.*)?$|^[A-Za-z_][A-Za-z0-9_]*=' | cut -d: -f1 | paste -sd, - || true)"
[ -z "$bad" ] || { echo "!!! Not KEY=value on line(s) $bad of $FILE" >&2; exit 1; }
count="$(grep -cE '^[A-Za-z_][A-Za-z0-9_]*=' "$FILE" || true)"
[ "$count" -gt 0 ] || { echo "!!! $FILE has no KEY=value lines" >&2; exit 1; }

echo "==> Uploading $FILE ($count setting(s)) as the PRODUCTION_ENV secret"
gh secret set PRODUCTION_ENV < "$FILE"

started="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
echo "==> Starting the Update production env workflow (dry run: $DRY_RUN)"
gh workflow run update-env.yml -f dry_run="$DRY_RUN"
if [ "$DRY_RUN" = true ]; then
    echo "    Note: the uploaded file is now the secret, so the next tag deploy applies it."
fi
[ "$WAIT" -eq 1 ] || exit 0

# Find the run just started (it can take a few seconds to appear).
run=""
for _ in $(seq 1 15); do
    run="$(gh run list --workflow update-env.yml --event workflow_dispatch --limit 1 \
        --json databaseId,createdAt -q ".[] | select(.createdAt >= \"$started\") | .databaseId")"
    [ -n "$run" ] && break
    sleep 2
done
[ -n "$run" ] || { echo "Could not find the workflow run; check the Actions tab" >&2; exit 1; }

status=0
gh run watch "$run" --exit-status >/dev/null || status=$?
# The merge step's output lists the keys (never values) that changed.
gh run view "$run" --log | grep -E '(added|changed|unchanged):|==>|!!!' | sed -E 's/^.*\t[0-9TZ:.-]+ //' || true
if [ "$status" -eq 0 ]; then
    echo "==> Done"
else
    echo "!!! The workflow failed: gh run view $run --log" >&2
fi
exit "$status"
