# Running the backend with Docker (local development)

`docker-compose.yml` at the project root starts the backend with the same
services as a real server: **MySQL 8**, **Redis 7**, the **queue worker** and
the **scheduler**, plus **Mailpit**, a local inbox that catches every email.
The frontend still runs with `npm run dev`.

| Container | What it is | On your PC |
|---|---|---|
| `backend` | PHP 8.5 + Laravel (PHP's built-in server), code mounted from `backend/` | http://localhost:8000 |
| `queue` | `php artisan queue:work` (code emails) | — |
| `scheduler` | `php artisan schedule:work` (submits quizzes whose time ran out) | — |
| `mysql` | MySQL 8.0, database `ecg_exam`, user `ecg` / `ecg-local` | `localhost:3307` |
| `redis` | Redis 7 (sessions, cache, rate limits) | `localhost:6379` |
| `mailpit` | Catches all mail | inbox http://localhost:8025 |

The settings in `docker-compose.yml` override `backend/.env` inside the
containers only, so `.env` keeps working outside Docker. The passwords are for
this local stack only.

## First time

Requires Docker Desktop (WSL 2 on Windows). Stop anything else on port 8000
(`php artisan serve`) first.

```bash
docker compose build
docker compose run --rm backend composer install
docker compose up -d
docker compose exec backend php artisan migrate --seed
```

`vendor/` lives in a Docker volume (read at Linux speed), not in your
`backend/vendor` folder, so the container needs its own `composer install`:
once now, and again whenever `composer.json` / `composer.lock` change.
Without it every request took ~15 s, because each of Laravel's thousands of
library files was read through the Windows folder mount. OPcache (in the
image) keeps compiled PHP in memory; together a request takes about a second.

The MySQL database starts empty: `migrate --seed` creates the tables and the
local demo accounts. To make your own Superadmin (IT) instead:

```bash
docker compose exec backend php artisan user:create-superadmin
```

Then start the frontend as usual (`cd frontend`, `npm run dev`) and open
http://localhost:3000.

## Every day

```bash
docker compose up -d      # start
docker compose down       # stop; the database and Redis data are kept
docker compose logs -f backend queue   # follow the logs
```

After pulling new code: `docker compose exec backend composer install` (if
the PHP packages changed) and `docker compose exec backend php artisan migrate`.
After changing `docker/backend/Dockerfile`: `docker compose up -d --build`.

## Looking inside

- **Redis:** `docker compose exec redis redis-cli`, then e.g. `KEYS *`,
  `TYPE <key>`, `TTL <key>`, `GET <key>`. Or connect RedisInsight to
  `localhost:6379`.
- **MySQL:** `docker compose exec mysql mysql -uecg -pecg-local ecg_exam`, or
  any MySQL client on `localhost:3307`.
- **Email:** every code email lands in http://localhost:8025 instead of being
  sent.

## Tests against MySQL (as CI)

```bash
docker compose exec mysql mysql -uroot -pecg-local-root -e "CREATE DATABASE IF NOT EXISTS testing; GRANT ALL ON testing.* TO 'ecg'@'%';"
docker compose exec -e DB_DATABASE=testing -e CACHE_STORE=array -e SESSION_DRIVER=array backend php vendor/bin/phpunit
```

## Starting over

`docker compose down -v` also deletes the MySQL and Redis data and the
`vendor` volume (volumes); run `composer install` again afterwards.

# Production images

`docker/production/Dockerfile` builds the two images a server runs. The code
is built into them, so nothing is mounted and nothing is installed when they
start.

| Image | What it is |
|---|---|
| `ecg-exam-web` | nginx: serves the built React app, sends `/api`, `/sanctum` and `/up` to the app, adds the security headers |
| `ecg-exam-app` | PHP-FPM + Laravel with production packages only. The same image runs the queue worker and the scheduler with a different command |

How it differs from the dev stack:

- **nginx + PHP-FPM** instead of PHP's built-in server: up to
  `PHP_FPM_MAX_CHILDREN` requests (default 40) are handled at the same time,
  instead of 4. Set it per server: roughly the RAM for PHP ÷ 60 MB.
- **OPcache never re-checks files** (`validate_timestamps=0`); the code can't
  change inside a running container.
- **Laravel caches** (`config:cache`, `route:cache`, `event:cache`) are built
  when each app container starts (`docker/production/entrypoint.sh`), from
  the server's environment variables.
- **No `.env` in the image** (`.dockerignore` keeps every `.env` out of the
  build). All settings come from the server's environment.
- Runs as the `www-data` user, not root; Alpine base images (fewer packages,
  fewer CVEs).

## Trying them on this computer

`docker-compose.prod.yml` runs the production images at
http://localhost:8080, with its own MySQL and Redis (it doesn't touch the dev
stack's data and can run alongside it).

```bash
docker compose -f docker-compose.prod.yml build
docker run --rm ecg-exam-app:latest php artisan key:generate --show
```

Copy the printed `base64:...` key, then in the same PowerShell window:

```powershell
$env:APP_KEY = "base64:...the key..."
docker compose -f docker-compose.prod.yml up -d
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
docker compose -f docker-compose.prod.yml exec app php artisan user:create-superadmin
```

The demo seeder only runs locally, so create the first Superadmin (IT) with
the last command. Emails are caught by this stack's own Mailpit: inbox at
http://localhost:8026 (this PC only, so candidates can't read each other's
codes).

### Candidates on the same network

Other devices reach the site at this PC's address instead of `localhost`. Find
it with `ipconfig` (IPv4 address of the Wi-Fi adapter), then start the stack
with it, in the same window as `APP_KEY`:

```powershell
$env:SITE_HOST = "192.168.1.20:8080"
docker compose -f docker-compose.prod.yml up -d
```

Set `SITE_HOST` on every `up`; without it the stack goes back to
`localhost:8080` and sign-in from other devices fails. Windows must also let
port 8080 in: mark the network as Private (Settings, Network and internet,
the network's properties) and, in an administrator PowerShell:

```powershell
New-NetFirewallRule -DisplayName "ECG exam trial 8080" -Direction Inbound -Protocol TCP -LocalPort 8080 -Action Allow -Profile Private
```

Remove it afterwards with `Remove-NetFirewallRule -DisplayName "ECG exam trial 8080"`.
Some office and guest Wi-Fi networks block devices from reaching each other;
a phone hotspot works for a small group.

Stop with `docker compose -f docker-compose.prod.yml down` (add `-v` to delete
its database too). After code changes, `build` again: the images contain the
code.

## On a real server

Same images and the same commands, with the server's own settings: a real
`APP_KEY` (kept, never regenerated: it decrypts the authenticator secrets),
`APP_URL`/`FRONTEND_URL`/`SANCTUM_STATEFUL_DOMAINS` set to the real domain,
`SESSION_SECURE_COOKIE=true` behind HTTPS, the real database and mail
settings. Run `php artisan migrate --force` once per release, from one app
container.
