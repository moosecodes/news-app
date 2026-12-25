<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

## Cipher News Application

This app uses Laravel Sail and Laravel Jetstream along with Vue 3 and Pinia.

These are the APIs that are consumed by this application:

- newsapi api
- newsdata api
- BBC News and NPR section RSS feeds, plus AI (Ars Technica, TechCrunch, MIT Technology Review) and crypto (Decrypt, Cointelegraph, The Block) feeds
- weather api
- OpenAI API (optional: story summaries and the briefing)

Machine learning (semantic search, story grouping, topic classification,
recommendations) lives in [`ml/`](ml/README.md), a Python service that runs
next to the app in Docker.

#### This application uses docker compose via Laravel Sail to start.
To start:
- run `composer install`
- run `npm ci` or `npm install` or `yarn install`
- run `npm run build` (optional)
- run `npm run dev`
- run `sail up -d` or `./vendor/bin/sail up -d`
- run `sail artisan queue:work`
- run `sail artisan websockets:serve`

#### Database migration commands:

`sail artisan migrate:refresh`

Create news articles table:
`sail artisan migrate:refresh --path=/database/migrations/articles`

Create landing page visits table:
`sail artisan migrate:refresh --path=/database/migrations/visits`

`sail artisan migrate:fresh`

#### Production

Runs at https://news.moosecodes.net on the shared droplet, in `/opt/news-app`, behind the edge Caddy proxy (app on `127.0.0.1:8130`).

- First-time server setup: run `bash serverConfig.sh` on the server as the `deploy` user. It is safe to re-run.
- Releases: push a version tag that is on `main`, e.g. `git tag -a v1.2.3 -m "what changed" && git push origin v1.2.3`. GitHub Actions runs CI, builds the app image (`deploy/app.Dockerfile`: PHP 8.2 on FrankenPHP, production dependencies, built frontend) and the ML image, and pushes both to `ghcr.io/moosecodes` tagged with the release. The server only pulls and starts them (`deploy/remote-deploy.sh` with `deploy/compose.production.yaml`): nothing is installed or built there. Then the workflow smoke-tests the site and creates a GitHub release.
- Each deploy runs migrations, health-checks the app and, if anything fails, starts the previous release again. The live release is in `/opt/news-app/.deployed-release`; the images of the live and previous releases are kept.
- Every container restarts on its own after a server reboot (`restart: unless-stopped`).
- The `scheduler` container fetches headlines every 3 hours (`news:fetch`), runs the ML pipeline every 5 minutes (`news:enrich`), and writes AI summaries every 15 minutes and the briefing at 07:00 and 17:00 (`news:digest`). Run any of them on the server with `cd /opt/news-app && NEWS_RELEASE=$(cat .deployed-release) docker compose -f deploy/compose.production.yaml exec app php artisan <command>`.
- AI summaries and the briefing need `OPENAI_API_KEY` in the server's `.env` (optional: `OPENAI_MODEL`, default `gpt-6-luna`; `OPENAI_REASONING_EFFORT`, default `low`, set it empty for a model without reasoning; `OPENAI_DAILY_SUMMARIES`, default 40). Without a key the rest of the site works and these features stay off.
- Production settings live in `news.env` in your local checkout (gitignored; the repo is public). Start from `news.env.example`, then run `deploy/push-env.sh`: it uploads the file as the `PRODUCTION_ENV` GitHub secret and runs the **Update production env** workflow, which merges it into `/opt/news-app/.env` and restarts the app. Only the keys in the file change. The previous `.env` is backed up on the server and restored if the app fails its health check. `APP_KEY`, `APP_PORT`, `DB_*`, `WWWUSER` and `WWWGROUP` are protected and must be edited on the server. `deploy/push-env.sh --dry-run` lists which keys would change, and every tag deploy applies the uploaded file too.
- Analytics and admin: the site counts page views and link clicks for every visitor and, after a visitor allows it in the consent banner, records mouse time, clicks and scroll depth as per-day heatmap counts (`resources/js/tracking/tracker.js`, stored by `app/Services/Analytics/Recorder.php`). Do Not Track and Global Privacy Control turn all of it off, and counts are deleted after `ANALYTICS_RETENTION_DAYS` (90) by `analytics:prune`. The admin screen at `/admin` (Overview, Heatmap, System, AI insights) is open to the accounts in `ADMIN_EMAILS` (comma-separated, in `news.env`); everyone else gets a 404. AI insights send only the combined counts to OpenAI, up to `ADMIN_INSIGHTS_DAILY` (10) reports a day.
- Fetch alert: `/health/news` reports how old each source's newest article is. The **News fetch alert** workflow checks it every hour from GitHub, so it works even when the server's scheduler is down; when a source has had no new article for 12 hours (`NEWS_STALE_HOURS`) or the site does not answer, it opens an issue labeled `news-fetch-alert` (you get an email), and closes it once fetching recovers. Run it by hand from the Actions tab.
