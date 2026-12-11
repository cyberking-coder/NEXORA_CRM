# Feature: platform foundation (Phase 1)

## Scope

Monorepo layout, data mode switch, Laravel API foundation, local infrastructure, CI, backups.

## Acceptance criteria

| # | Criterion | How it is proven | Result |
| --- | --- | --- | --- |
| 1 | The front end lives in `/web` and Netlify builds it from there | `netlify.toml` base `web`; `npm run build` in `web/` | Pass |
| 2 | Design unchanged: QA matrix passes with zero axe violations | `npm run qa`: 80/80, 5 pages × 4 widths × 4 states | Pass |
| 3 | `NEXT_PUBLIC_DATA_MODE=mock` shows sample data with a "Demo data" banner | QA screenshots, e.g. `docs/qa/screens/dashboard-1440-populated.png`, `dashboard-390-populated.png` | Pass |
| 4 | `NEXT_PUBLIC_DATA_MODE=live` contains no sample data | `npm run build:live && npm run check:live-bundle` (CI); the same check fails on a demo build | Pass |
| 5 | Live mode never invents data: unconnected functions fail clearly, and the app shows a holding screen that reports API reachability | `web/lib/live/api.test.ts`; screenshots below; API stopped → "API not reachable: Can't reach the server…" | Pass |
| 6 | API answers liveness and readiness; readiness is 503 when a dependency is down | `tests/Feature/Platform/HealthTest.php` | Pass |
| 7 | Every API error is problem+json with a stable code and the request id | `tests/Feature/Platform/ProblemDetailsTest.php` | Pass |
| 8 | Rate limits 120/min per user, 600/min per token, 30/min auth; 429 is problem+json with Retry-After | `ConfigurationTest`, `ProblemDetailsTest` | Pass |
| 9 | CORS allows only the app origin with credentials; security headers on every response | `HttpHeadersTest` | Pass |
| 10 | Horizon queues per spec, PDF queue capped at 2; scheduler in Asia/Kolkata | `ConfigurationTest`; `php artisan schedule:list` | Pass |
| 11 | Failed jobs alert ops once per job class per window, or only log when no channel is set | `FailedJobAlertTest` | Pass |
| 12 | Horizon, Pulse and API docs are closed outside local | `HttpHeadersTest` | Pass |
| 13 | Larastan level 8, Pint, architecture rules | CI `api` job | Pass |
| 14 | No mock, simulated or fake behaviour in runtime code | `scripts/ci/check-no-simulation.sh` (CI) | Pass |
| 15 | Backup + binlog restore to a point in time works | `infra/scripts/restore-drill.sh`; RUNBOOK §9 drill log | Pass (local); staging drill pending |
| 16 | No secrets in git; dependency audits clean of high/critical | gitleaks, `npm audit`, `composer audit` (CI) | Pass |

## Screenshots

Live mode holding screen with the local API running:

| 1440 | 390 |
| --- | --- |
| ![Live gate 1440](../phase-1/live-gate-1440.png) | ![Live gate 390](../phase-1/live-gate-390.png) |

Demo mode with the banner: `docs/qa/screens/dashboard-1440-populated.png` and
`docs/qa/screens/dashboard-390-populated.png`.
