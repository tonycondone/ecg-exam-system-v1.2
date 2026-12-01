# Production deployment notes for the ECG Question Bank exam hall

This is the companion to the artifacts in this directory:

- `nginx/ecg-exam` — nginx site config
- `php-fpm/ecg-exam.pool` — PHP-FPM pool
- `env/ecg-exam.env.example` — production `.env` shape
- `README.md` — what was found and what is still unverified

These notes are the sizing rationale and the setup order for the ~500 concurrent
candidate target. They assume one exam hall, one public IP for the candidates
by default, and HTTPS at the edge.

## What this repo already is

- Backend: Laravel 12, REST API under `/api/v1`, Sanctum cookie sessions,
  candidate quiz flow under `/api/v1/candidate/*`. The candidate endpoints are
  the hot path: sign-in once, then a clock poll every 30 s and an answer save
  per question as the candidate clicks.
- Frontend: React SPA built by Vite to `frontend/dist/`. In production the
  built tree is served as static files and `/api` + `/sanctum/csrf-cookie` are
  proxied to PHP.
- Existing docs: `README.md`, `how-to-run.md`, `docs/DEPLOYMENT.md` describe the
  app but not an nginx/PHP-FPM sizing.
- Load-test tooling: `tools/loadtest/setup.php` creates a test quiz + candidates,
  `tools/loadtest/run.mjs` drives them through the real API. Use this in staging,
  never against production.

## Setup order

1. Replace every `PLACEHOLDER` in this directory:
   - `YOUR_DOMAIN`, `FRONTEND_DIR`, `BACKEND_DIR`
   - SSL certificate and key paths
   - DB host/username/password
   - Redis host/password
   - SMTP credentials
   - `TRUSTED_PROXIES`
   - session domain if cookie sharing across subdomains is needed

2. Build the frontend on the deploy host or in CI:
   ```
   cd frontend
   npm ci
   npm run build
   ```
   Verify the build output lands where nginx expects it (`FRONTEND_DIR`).

3. Stand up MySQL and Redis on the target hosts. For one app server under this
   load, put both on the same private network as the app server or on dedicated
   small instances; do not share the public candidate-facing network for internal
   services if you can avoid it.

4. Configure MySQL:
   - Production database, not SQLite.
   - `max_connections` should be at least: PHP workers that may be connected to
     MySQL at once plus a reserve for maintenance/backup/queues. If
     `pm.max_children = 32` and each worker may open a DB connection, budget at
     least 32 DB connections for PHP plus several more for queue workers, artisan
     commands, and admin tooling. Do not let PHP-FPM max children approach
     MySQL max_connections without reserve.
   - Ensure the candidate hot paths can use their indexes:
     - `quiz_invitations.quiz_id`
     - `quiz_invitations.(quiz_id, candidate_id)` unique
     - `quiz_attempts` lookup by invitation
     - `attempt_questions.(quiz_attempt_id, position)` unique and by `id`
   - If you enable TLS to MySQL, also configure `MYSQL_ATTR_SSL_CA` in the
     environment so the app's MySQL SSL path does not regress.

5. Configure Redis:
   - Use it for both sessions and cache in production.
   - Use separate logical DB indexes if you want cache clears to not touch the
     session store; the repo already defaults `REDIS_CACHE_DB=1` and
     `REDIS_DB=0`.
   - Enable auth and set `REDIS_PASSWORD`. Do not expose Redis to the public
     candidate network.

6. Install PHP with the extensions the repo requires for production:
   - The repo's `requirements.txt` and `backend/README.md` list the required PHP
     extensions. The `redis` PHP extension is required when `CACHE_STORE=redis`.
   - Enable OPcache for production. A typical production OPcache shape for a
     Laravel app:
     ```
     opcache.enable=1
     opcache.enable_cli=0
     opcache.memory_consumption=256
     opcache.interned_strings_buffer=16
     opcache.max_accelerated_files=20000
     opcache.validate_timestamps=0
     opcache_revalidate_freq=0
     ```
     `validate_timestamps=0` is the production setting: deploy a new release by
     clearing OPcache or restarting PHP-FPM, not by relying on file mtimes.

7. Deploy the backend:
   - Copy `env/ecg-exam.env.example` to `.env`, fill every placeholder, generate
     `APP_KEY`.
   - Run migrations and any required seeding only in the appropriate
     environment, per the repo docs. Do not run the local seeder in production.
   - Cache config, routes and events for production:
     ```
     php artisan config:cache
     php artisan route:cache
     php artisan event:cache
     ```
   - The app is already configured to trust only proxies listed in
     `TRUSTED_PROXIES`, and that setting is read from config at runtime so it
     survives `config:cache`. Set it to the actual proxy chain; if nginx is the
     only proxy and the app talks to PHP over a local socket, an empty value is
     acceptable only if you understand that direct clients cannot spoof
     `X-Forwarded-*` and the rate limiter will see the proxy IP unless you set
     this correctly.
   - Run a queue worker (`php artisan queue:work`) for access-code emails and
     keep the Laravel scheduler running (cron calling `php artisan schedule:run`
     every minute, or a `schedule:work` service). The schedule submits expired
     quizzes every minute and runs `privacy:prune` daily at 02:30; without the
     scheduler, the retention periods in PRIVACY.md are not applied.

8. Install the PHP-FPM pool:
   - Place `php-fpm/ecg-exam.pool` where your OS PHP-FPM expects pool files.
   - Ensure the socket path, owner, group and mode match what the nginx config
     expects.
   - Start/enable PHP-FPM.

9. Install the nginx site:
   - Place `nginx/ecg-exam`, update globals if needed, enable the site, test
     config, reload.
   - Test that `/sanctum/csrf-cookie`, `/api/v1/...` and the frontend static
     files all return what you expect from a browser on the public hostname.

10. Run the health check from outside:
    ```
    curl -s -o /dev/null -w "%{http_code}" https://YOUR_DOMAIN/up
    ```
    The repo expects `200` from a healthy backend.

11. Validate in staging with the load-test tooling before any exam.

## Sizing rationale and arithmetic

### nginx

The candidate-facing requirement is about 500 concurrent clients, not 500
requests per second all the time. The steady state is:

- Clock poll: 500 clients / 30 s ≈ 16.7 req/s
- Answer saves: spread over a 30-minute quiz, this is small on average but
  bursty at quiz start and around each click
- Retries: when a candidate's save fails, it retries every 3 s; this is the
  load you most want headroom for because it is bursty and can be triggered by
  a network problem affecting many clients at once

nginx's job here is mainly TLS, compression, buffering and proxying. A single
worker with 1024 connections is already enough for 500 concurrent clients, but
run at least 2 workers so one core is not the bottleneck. The real limit is
usually farther downstream.

Recommended starting point for one box:

- `worker_processes auto`
- `worker_connections 1024`
- file descriptors high enough for `worker_processes * worker_connections` plus
  upstream sockets, TLS, logs, etc.
- `keepalive 16` to PHP-FPM
- reasonable proxy timeouts (10 s connect, 30 s read) and buffering on

The nginx config in this directory already reflects that.

### PHP-FPM

One worker can handle about `1 / average_request_time` requests per second. With
the assumption of 150 ms average request time, that is about 6.7 req/s per
worker.

A conservative planning peak for 500 concurrent candidates is roughly
30-60 req/s sustained with short spikes higher during sign-in start-up and during
any network trouble that triggers retries. To serve a 60 req/s spike without
queueing, you need about 9 workers doing candidate work; the pool default of 32
workers is a starting point with margin for retries, admin traffic and the
possibility that average request time is worse than 150 ms once you have real
DB/Redis load.

The important relationship is not "500 clients = 500 workers". It is:

- concurrent requests in flight at peak ≈ peak req/s * average request time
- PHP-FPM needs enough workers for that peak, plus headroom

The pool config includes that arithmetic in comments and marks the 150 ms
request time and the 100 MB per-worker memory as assumptions. Replace both with
measured numbers from staging.

Per-worker memory planning example with placeholders:

- `pm.max_children = 32`
- assumed per-worker resident memory = 100 MB
- PHP worker RAM ≈ 3.2 GB before OS, nginx, MySQL client buffers and Redis
  connections

If the host cannot afford that, do not just lower `pm.max_children` and hope;
lower average request time first (Redis sessions and cache, MySQL indexes,
OPcache, avoiding cold boots), or add a second app server.

### MySQL

MySQL is the real risk for 500 concurrent cookie sessions plus per-question
saves plus clock polls. The candidate hot paths are indexed, which helps, but you
still need:

- Enough `max_connections` for PHP workers plus reserve
- Enough CPU/IO for the transaction on quiz start and the submit/mark path
- A fast path for `last_seen_at` updates and clock reads

This repo already uses `InnoDB` and proper indexes for the candidate tables, so
the main unanswered question is host sizing, which needs a staging load test.

### Redis

Redis is used for sessions and cache. For 500 concurrent sessions, Redis is far
cheaper than hitting the session table on the primary DB for every cookie
validation and clock poll. This is why the production `.env.example` in this
directory defaults `SESSION_DRIVER=redis` and `CACHE_STORE=redis`.

### Rate limits

The app already throttles candidate sign-in and per-candidate answer saves, and
the per-candidate answer limiter is keyed on the candidate session, not the
request IP. That is the important property for a shared-IP exam hall.

The limiters are in `backend/app/Providers/AppServiceProvider.php`:

- Signed-in candidates get 2x `API_THROTTLE_PER_MINUTE`, keyed on their
  candidate session, so honest save retries during a network blip are not
  rejected and a shared hall IP doesn't matter once they are in.
- Candidate sign-in is limited to 10 per minute per email, with a
  `TWO_FACTOR_IP_THROTTLE` flood ceiling per IP.
- Before sign-in, every request from one IP (the whole hall behind NAT) shares
  `API_THROTTLE_PER_MINUTE`. Each candidate needs about 2-3 requests to sign in.

Tuning guidance:

- Set `API_THROTTLE_PER_MINUTE` so the whole hall can sign in at once: 600
  covers ~200-300 candidates in the same minute (120 covers only ~40-60, and
  the rest see "Too Many Attempts" until the minute passes).
- Keep `TWO_FACTOR_IP_THROTTLE` at 300 or above for one hall.
- If your hall is larger than ~500 candidates, scale both `API_THROTTLE_PER_MINUTE`
  and `TWO_FACTOR_IP_THROTTLE` together. Do not raise them just to force a load
  test to pass against a host that is too small — add headroom first.
- Load test with `tools/loadtest` on staging at the hall's real size before
  the exam.

## Pass/fail thresholds for the load test

Run the load test in staging against a deployment that mirrors production as
closely as you can: same PHP-FPM pool, same Redis, same MySQL sizing, same nginx
config, same `APP_ENV=production` and config/route/event caching.

Suggested target:

- 500 concurrent candidates, arriving over a short ramp, sitting a quiz with the
  repo's load-test quiz shape
- Measure:
  - nginx active connections and request rate
  - PHP-FPM pool status: active/idle workers, queue length, max children reached
  - PHP slow log sample at peak
  - MySQL: active connections, thread running, slow queries, IO wait
  - Redis: connected clients, command rate, latency
  - Host: CPU, memory, network, load average
  - Application: p95 and p99 latency per endpoint, error rate, 429 rate

Suggested pass thresholds, to be refined with a staging run:

- p95 candidate answer save and clock poll latency low enough that the exam is
  usable from the candidate's point of view; the brief did not give a hard number,
  so set one from staging, but 500 concurrent candidates should not meaningfully
  slow down a save.
- No sustained PHP-FPM queueing at peak; `pm.max_children` should not sit at the
  ceiling for extended periods.
- 429 rate near zero for honest candidate traffic; the per-candidate limiter may
  still trigger for a client that genuinely exceeds its own 2x rate, but a whole
  hall should not be 429'd because of shared IP.
- No PostgreSQL/SQLite-shaped failures: production is MySQL, sessions and cache
  are Redis, and the app should not fall back paths that indicate misconfiguration.
- Host CPU and memory should not be pinned at saturation; if they are, the
  bottleneck is the host, not the app, and the next move is more headroom or a
  second app server.

Fail means: add headroom, measure, re-test. Do not tune the rate limits upward
just to make a load test pass against a host that is too small.

## Pre-exam checklist

- `[ ]` `APP_ENV=production`, `APP_DEBUG=false`
- `[ ]` `APP_KEY` set and `config:cache`, `route:cache`, `event:cache` run
- `[ ]` MySQL is production DB, not SQLite
- `[ ]` Sessions and cache are on Redis, with auth and private network
- `[ ]` `TRUSTED_PROXIES` set to the real proxy chain
- `[ ]` `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS` match the public
      frontend hostname exactly
- `[ ]` `SESSION_SECURE_COOKIE=true`
- `[ ]` OPcache enabled for production, timestamps validation off
- `[ ]` PHP-FPM pool and nginx sized and tested; slow log on
- `[ ]` MySQL `max_connections` budgeted for PHP workers plus reserve
- `[ ]` Frontend built and served as static files; index.html not cached long;
      hashed assets cached forever
- `[ ]` Health endpoint reachable from outside
- `[ ]` SMTP/email path for quiz codes tested
- `[ ]` Backups and rollback path documented and tested
- `[ ]` Load test run in staging before the exam and the pass/fail thresholds met

## Multi-app-server note

If you scale to more than one app server behind one nginx/load balancer:

- Centralize sessions and cache in Redis, not local files or local DB.
- If you use several PHP-FPM app servers behind nginx, make the nginx upstream a
  tcp upstream with several servers and a consistent balancing choice. Cookie
  sessions mean you do not strictly need sticky sessions for every request, but
  you do need the session store shared, and you may want sticky sessions for the
  Sanctum CSRF cookie seeding path if your load balancer or proxy shape makes the
  cookie acquisition path inconsistent.
- Shared cache is part of the app already; the scaling risk is Redis capacity and
  DB capacity, not the app servers themselves, once the session store is off the
  primary DB.
- Keep `TRUSTED_PROXIES` covering the LB/nginx chain so the app sees each
  candidate's real IP for rate limiting and audit logs.

## Discrepancies with the brief

None that I followed against the repo. The repo already matches the brief's
production shape: MySQL path, Redis for sessions/cache, Sanctum stateful domains,
CORS, trusted proxies, and frontend as static files plus `/api` and
`/sanctum/csrf-cookie` proxied to the backend. The main thing the repo lacks is
a concrete nginx/PHP-FPM deployment artifact, which is what this directory adds.

One thing the brief mentioned that I could not verify from the repo alone: the
exact live request latency and per-worker memory for this app under 500 concurrent
candidates. The sizing numbers here are arithmetic from the brief's stated traffic
pattern plus reasonable assumptions, and they must be validated with a staging
load test.

## What I could not verify without a live environment

- Real request latency and per-worker memory under load.
- That the MySQL connection budget, Redis capacity, nginx worker connections and
  file-descriptor limits are reachable on the target host.
- That the built frontend output layout matches what nginx expects, because the
  repo does not ship a built `frontend/dist/`.
- That the email/SMTP path actually delivers quiz codes at exam time.
