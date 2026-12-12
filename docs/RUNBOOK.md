# NEXORA runbook

Operational guide for developers and whoever runs NEXORA in staging and production.
Decisions referenced as D-nnn are in [DECISIONS.md](DECISIONS.md).

## 1. Repository layout

| Path | What |
| --- | --- |
| `web/` | Next.js 15 front end (Netlify) |
| `api/` | Laravel 12 API, PHP 8.4 (modules in `api/app/Modules`) |
| `infra/` | Docker images, `docker-compose.yml`, backup and restore scripts |
| `docs/` | Audit, decisions, runbook, approvals, QA results, feature acceptance |
| `scripts/ci/` | Repository-wide CI checks |

## 2. Environments

| Environment | Front end | API | Data mode | Session cookie |
| --- | --- | --- | --- | --- |
| Production | app.nexora.in (Netlify) | api.nexora.in | live | `nexora_session` on `.nexora.in` |
| Staging | staging.nexora.in (Netlify) | api.staging.nexora.in | live | `nexora_staging_session` on `.staging.nexora.in` |
| Demo | nexoracrmbyritesh.netlify.app | none | mock (sample data, "Demo data" banner) | none |
| Local | localhost:3000 | localhost:8000 | mock or live | `nexora_local_session` |

Netlify environment variables (Site settings → Environment variables), per site:

| Variable | Demo | Staging | Production |
| --- | --- | --- | --- |
| `NEXT_PUBLIC_DATA_MODE` | `mock` (or unset) | `live` | `live` |
| `NEXT_PUBLIC_API_URL` | unset | `https://api.staging.nexora.in` | `https://api.nexora.in` |

Before DNS for nexora.in is live, the staging site may proxy `/api/*` and `/sanctum/*` to the
staging API (commented block in `netlify.toml`, D-032). Webhooks never use the proxy.

## 3. Local development

Requirements: Node 20+, PHP 8.4 with `pdo_mysql`, `redis`, `intl`, `bcmath`, `pcntl`, `zip`,
`gd`; Composer 2; MySQL 8.4; Redis 7. Or use Docker for everything except the front end.

### Front end

```bash
cd web
npm ci
npm run dev                         # http://localhost:3000, sample data
NEXT_PUBLIC_DATA_MODE=live NEXT_PUBLIC_API_URL=http://localhost:8000 npm run dev
```

Checks: `npm run lint`, `npm run typecheck`, `npm test`, `npm run build:live && npm run check:live-bundle`,
and the QA matrix (`npm run build && npx next start -p 3000`, then `npm run qa`).

### API with Docker

```bash
cp api/.env.example api/.env
docker compose -f infra/docker-compose.yml up -d --build
docker compose -f infra/docker-compose.yml exec api php artisan key:generate
docker compose -f infra/docker-compose.yml exec api php artisan migrate
curl http://localhost:8000/api/v1/health
```

Mailpit: http://localhost:8025 · MinIO console: http://localhost:9001 (nexora / nexora-local-only) ·
optional n8n: add `--profile n8n`, then http://localhost:5678.

### API without Docker

```bash
cd api
composer install
cp .env.example .env && php artisan key:generate
mysql -uroot -e "CREATE DATABASE nexora; CREATE DATABASE nexora_test;
  CREATE USER 'nexora'@'localhost' IDENTIFIED BY 'nexora';
  GRANT ALL ON nexora.* TO 'nexora'@'localhost'; GRANT ALL ON nexora_test.* TO 'nexora'@'localhost';"
php artisan migrate
php artisan serve                   # http://localhost:8000
php artisan horizon                 # queue workers (another terminal)
php artisan schedule:work           # scheduler (another terminal)
```

Checks: `vendor/bin/pest`, `vendor/bin/phpstan analyse` (Larastan level 8), `vendor/bin/pint --test`.

### Localhost hosting (Phase 2, D-057)

Until the Mumbai services are approved, everything runs on one machine:

| Service | Local | Later (Mumbai) | `.env` keys |
| --- | --- | --- | --- |
| MySQL 8.4 (binlog + GTID) | `127.0.0.1:3306`, databases `nexora`, `nexora_test` | managed MySQL 8.4 with PITR | `DB_*` |
| Redis 7 (sessions, cache, queues) | `127.0.0.1:6379` | managed Redis | `REDIS_*` |
| S3 | MinIO `127.0.0.1:9000`, bucket `nexora-local-files`, `AWS_USE_PATH_STYLE_ENDPOINT=true` | S3 ap-south-1 | `FILESYSTEM_DISK=s3`, `AWS_*` |
| Mail | `MAIL_MAILER=log` (codes appear in `storage/logs`) or Mailpit | Amazon SES | `MAIL_*` |

Web against the local API:

```bash
cd web && NEXT_PUBLIC_DATA_MODE=live NEXT_PUBLIC_API_URL=http://localhost:8000 npm run dev
```

Use `localhost` for both (not `127.0.0.1`), so the session cookie is shared:
`SANCTUM_STATEFUL_DOMAINS=localhost:3000`, `FRONTEND_URL=http://localhost:3000`.

If the shell already exports `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` (some cloud
workstations do), they override `.env` and MinIO rejects them. Run commands with those
variables removed:

```bash
env -u AWS_ACCESS_KEY_ID -u AWS_SECRET_ACCESS_KEY php artisan serve
```

### Identity operations

| Task | Command |
| --- | --- |
| Sync roles and permissions after a deploy (always) | `php artisan nexora:permissions:sync` |
| Regenerate `docs/PERMISSIONS.md` after editing `config/permissions.php` | `php artisan nexora:permissions:doc` (CI runs `--check`) |
| Create a super-admin (prompts for password, prints the TOTP secret) | `php artisan nexora:admin:create` |
| Open the admin panel from another IP | set `ADMIN_IP_ALLOWLIST=203.0.113.4,…`; anything else gets 404 |
| Turn off self-service sign-up | `REGISTRATION_ENABLED=false` |
| Enable Google sign-in | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` (APPROVALS #14); redirect URI `{APP_URL}/auth/google/callback` |

### CRM operations (Phase 3)

**Workers.** Imports, exports and queued bulk changes run on the `redis-long` connection
(D-084); file checks and export emails on `default`. Horizon runs both. Without Horizon (for
example on a laptop), start two workers:

```bash
php artisan queue:work redis --queue=critical,default,low
php artisan queue:work redis-long --queue=imports,reports --timeout=900
```

**Files (D-074).** Browsers upload straight to the bucket, so the bucket must accept `PUT`
from the app's origin, and the web build must allow it in its CSP:

| Where | Setting |
| --- | --- |
| Web build | `NEXT_PUBLIC_UPLOAD_ORIGIN` = the bucket's origin (local `http://127.0.0.1:9000`; S3 `https://<bucket>.s3.ap-south-1.amazonaws.com`) |
| S3 bucket CORS | AllowedOrigins = the app origin(s); AllowedMethods = `PUT`, `GET`; AllowedHeaders = `Content-Type`; MaxAgeSeconds = 3000 |
| MinIO (local) | allows any origin by default; nothing to set |

Virus scanning: set `CLAMAV_HOST`/`CLAMAV_PORT` to a running clamd (compose service `clamav`).
`FILES_SCAN_REQUIRED=true` (production default) refuses files when no scanner answers; with
it off, files are marked "not scanned". If uploads sit in "verifying" for about 30 s per
attempt, `CLAMAV_HOST` points at a scanner that isn't running: start it or clear the variable
locally.

**Imports and exports.** Imports take CSV/XLSX up to 50,000 rows, must be previewed before they
start (D-091), stop creating at the plan's contact limit (D-082), and can be undone for 24 h
(D-080). Exports are queued and emailed as 24-hour links (D-089), so mail must work: locally
`MAIL_MAILER=log` (the link appears in `storage/logs/laravel.log`) or Mailpit; production SES
(APPROVALS #10). A stuck import shows `running`: check `php artisan horizon` / the
`redis-long` worker, then `failed_jobs`.

**Performance check (spec §16).** On a development or staging database:

```bash
php scripts/perf/crm-load.php seed      # once: "Load Test Co" with 100k contacts
php scripts/perf/crm-load.php measure   # p95 per endpoint against the targets
php scripts/perf/crm-load.php drop      # remove it again
```

The script refuses to run in production and writes only to the business it creates.

## 4. API conventions (implemented in Phase 1)

- Base path `/api/v1`. JSON only; API routes force `Accept: application/json`.
- Errors: RFC 9457 `application/problem+json` with `type`, `title`, `status`, `detail`, stable
  `code`, `request_id`, and `errors` for 422. Clients branch on `code`.
  Codes so far: `validation.failed`, `auth.unauthenticated`, `auth.csrf_mismatch`,
  `auth.forbidden`, `resource.not_found`, `http.method_not_allowed`, `rate_limited`,
  `service.unavailable`, `server.error`.
- Every response carries `X-Request-Id` (a safe incoming id from the load balancer is kept).
  Quote it in support tickets; it is in every log line.
- Rate limits: 120/min per user (or IP when signed out), 600/min per API token, 30/min on auth
  routes (`throttle:auth`). The liveness probe is not limited.
- CORS: only `CORS_ALLOWED_ORIGINS`, with credentials. Security headers on every response, a
  deny-all CSP on API responses, HSTS on HTTPS.
- OpenAPI docs: `/docs/api` (Scramble). Open locally and when `API_DOCS_ENABLED=true`.

## 5. Health checks

| Endpoint | Use | Checks |
| --- | --- | --- |
| `GET /api/v1/health` | liveness (process up) | none; returns version and time |
| `GET /api/v1/health/ready` | load balancer readiness, uptime monitor | database, Redis, cache, queue, storage; 503 if any fails |
| `php artisan nexora:health` | worker and scheduler container health check | same as readiness; exit 1 on failure |

Failure reasons are logged (`Readiness check failed`), never returned.

## 6. Queues (Horizon)

| Queue | Supervisor | Use | Tries / timeout | Wait alert |
| --- | --- | --- | --- | --- |
| `critical` | critical | payment webhooks, security emails | 5 / 30 s | 30 s |
| `default` | default | general work | 3 / 60 s | 2 min |
| `low` | default | housekeeping | 3 / 60 s | 1 h |
| `integrations` | integrations | provider calls and webhook processing | 5 / 60 s (backoff 1 m, 5 m, 30 m, 2 h) | 5 min |
| `automations` | automations | automation runs | 3 / 120 s | 5 min |
| `reports` | reports (`redis-long`) | exports, scheduled reports (one per business at a time) | 3 / 15 min | 30 min |
| `imports` | reports (`redis-long`) | CSV/XLSX imports, queued bulk changes (one per business at a time) | 3 / 15 min | 30 min |
| `pdf` | pdf (max 2 processes) | invoice PDFs via the render worker | 3 / 45 s | 2 min |

Dashboard: `/horizon` (local only until the super-admin guard ships in Phase 2).
A job that exhausts its retries lands in `failed_jobs`, is logged at `critical`, and alerts
`OPS_SLACK_WEBHOOK_URL` and/or `OPS_ALERT_EMAIL` (one alert per job class per 10 minutes).
Retry: `php artisan queue:retry <uuid>` or from Horizon.

## 7. Scheduler

Runs as its own process (`php artisan schedule:work`, or cron `* * * * * php artisan schedule:run`).
Times are Asia/Kolkata.

| Job | When (IST) |
| --- | --- |
| `horizon:snapshot` | every 5 minutes |
| `queue:prune-failed --hours=720` | 03:10 daily |
| `queue:prune-batches --hours=168` | 03:20 daily |
| `sanctum:prune-expired --hours=24` | 03:30 daily |
| `crm:maintain reassign` (new leads not contacted within their rule's reassign time) | every 5 minutes |
| `crm:maintain rescore` (lead scores) | 02:40 daily |
| `crm:maintain purge` (30-day bin, expired files; D-088) | 03:50 daily |

## 8. Monitoring

- Errors: Sentry when `SENTRY_LARAVEL_DSN` is set (PII off by default).
- Performance: Pulse at `/pulse` (local only until Phase 2).
- Logs: stderr in containers, with `request_id` in context.
- Uptime: point the monitor at `/api/v1/health/ready`.

## 9. Backups and restore (D-043)

Targets: RPO ≤ 15 minutes, RTO ≤ 4 hours.

| What | How | Kept |
| --- | --- | --- |
| Database snapshots | managed MySQL automated daily snapshot | 30 days |
| Point-in-time recovery | managed MySQL binlog retention | 7 days |
| Logical backups (self-hosted, before risky migrations) | `infra/scripts/mysql-backup.sh <db> <dir>` | per policy |
| Files | S3 bucket versioning + lifecycle on non-current versions | 30 days |

### Restoring to a point in time (self-hosted MySQL)

1. Stop writes: put the API in maintenance mode (`php artisan down`) and stop Horizon.
2. Find the last good moment: the binlog position or time just before the bad transaction
   (`mysqlbinlog --base64-output=decode-rows -v binlog.0000NN | less`).
3. Restore the most recent backup into a new database.
4. Replay binlogs from the backup's coordinates (in the dump header) to the last good position:
   `mysqlbinlog --start-position=<from dump> --stop-position=<last good> --rewrite-db='nexora->nexora_restored' --database=nexora_restored binlog.0000NN … | mysql`.
   `--rewrite-db` is applied before `--database`, so the filter names the restored database.
5. Verify counts and spot-check records, switch the app to the restored database, `php artisan up`.

Restoring into the same server with GTIDs on (the drill does this): drop the dump's
`SET @@GLOBAL.GTID_PURGED` line and add `--skip-gtids` to `mysqlbinlog`, otherwise the server
skips the replayed transactions as already executed (D-069).

With managed MySQL, use the provider's "restore to point in time" into a new instance, verify,
then switch `DB_HOST`.

### Restore drill log

The drill (`infra/scripts/restore-drill.sh`) builds a 10,000-row table, takes a backup, writes
500 more rows, marks the recovery point, runs an accidental `DELETE`, then restores backup +
binlog into a new database and compares row count and `CHECKSUM TABLE`.

| Date | Where | Data | Result | Restore time | By |
| --- | --- | --- | --- | --- | --- |
| 2026-12-11 | Local MySQL 8.0.46 (development container) | 10,500 rows | PASS: 10,500 rows, checksum matched | < 1 s | Phase 1 build |
| 2026-12-11 | Local MySQL 8.4.2, binlog + GTID on (Phase 2 localhost hosting) | 10,500 rows | PASS: 10,500 rows, checksum matched | < 1 s (whole drill 0.6 s) | Phase 2 build |
| _pending_ | Staging, managed MySQL 8.4, provider PITR | staging copy | — | — | first drill once staging exists, then monthly |

The local drill proves the scripts and procedure. RTO must be measured on staging with a
production-sized copy; that drill is a Phase 2 exit task.

## 10. Deploying (outline; detailed once staging is provisioned)

1. CI green on the branch (web, api, security).
2. Build the API image (`infra/docker/php/Dockerfile`, target `app`) with `APP_VERSION=<git sha>`.
3. `php artisan migrate --force` (destructive commands are refused in production), then
   `php artisan nexora:permissions:sync`.
4. Roll API, Horizon (`php artisan horizon:terminate` for a graceful restart) and scheduler.
5. Netlify deploys the front end from the branch with the site's environment variables.
