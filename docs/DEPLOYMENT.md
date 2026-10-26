# Deploying to production

Step-by-step for putting this release on the production server. Work through
it top to bottom; each step says what to run and how to check it worked.

This release turns the system into a **question bank** (no exams, no
candidates), adds two-factor sign-in for everyone, caches the organisation
tree, adds database indexes, and moves login sessions to Redis.

> The security settings that must always be right in production (APP_DEBUG,
> HTTPS cookies, CORS, trusted proxies, ...) are listed in the README under
> **Production hardening**. This guide assumes those are in place and covers
> what this release adds or changes.

---

## 0. What the server needs

| Component | Version | Notes |
|---|---|---|
| PHP | **8.5.12+** recommended; at least 8.2.35, 8.3.36 or 8.4.27 | Older releases are open to the PHP2Shell remote-code-execution flaws (CVE-2026-109618/109619, fixed 21 Oct 2026); the app refuses to start on PHP below 8.2.35. Extensions: `pdo_mysql`, `redis` (phpredis), `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `ctype`, `bcmath` |
| MySQL | 8.0+ | |
| Redis | 7+ | Holds sessions (db 0) and the cache (db 1) |
| Node.js | 20+ | Only to build the frontend; not needed at runtime |
| HTTPS | required | Session cookies are `Secure`; sign-in will not work over plain HTTP |
| Browsers (users, lab PCs) | Chrome/Edge 111+, Safari 16.4+, Firefox 128+ | The interface uses Tailwind CSS 4; older browsers show pages unstyled |

The server must be able to reach `https://api.pwnedpasswords.com` (outbound
HTTPS). New passwords are checked against known data breaches; only the
first 5 characters of a hash are sent. If it can't be reached, passwords are
still accepted (the check is skipped, never blocking). To turn it off
deliberately: `PASSWORD_BREACH_CHECK=false`.

---

## 1. Back up first

This release contains a migration that **permanently deletes exam data and
changes every candidate into a deactivated examiner** (see step 4). Take both
backups before doing anything else:

```bash
mysqldump --single-transaction -u <user> -p <database> > ecg-before-question-bank-$(date +%F).sql
cp backend/.env backend/.env.before-question-bank
```

Check the dump is not empty (`ls -lh`) and keep it somewhere off the server.

---

## 2. Set up Redis

Edit the Redis config (usually `/etc/redis/redis.conf`), then restart Redis.

```conf
# Only this server may connect; never expose Redis to the network.
bind 127.0.0.1 ::1
protected-mode yes

# Require a password (put the same value in REDIS_PASSWORD, step 3).
requirepass <a-long-random-password>

# Save to disk, so a Redis restart does NOT sign everybody out.
appendonly yes
appendfsync everysec

# Leave headroom; sessions and cache entries all expire on their own.
maxmemory 512mb
maxmemory-policy volatile-lru
```

```bash
sudo systemctl restart redis
redis-cli -a '<password>' ping          # → PONG
redis-cli -a '<password>' config get appendonly   # → appendonly yes
```

`maxmemory` of 512 MB is generous for this system (a session is a few KB). If
Redis ever fills up, the oldest entries are evicted, which signs those users
out; watch memory with `redis-cli -a '<password>' info memory`.

---

## 3. Update `backend/.env`

Change or add these lines (leave everything else as it is):

```dotenv
# Sessions in Redis (database 0). Cache stays in Redis database 1, so
# `php artisan cache:clear` never signs anyone out.
SESSION_DRIVER=redis
CACHE_STORE=redis

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=<the requirepass value from step 2>
REDIS_DB=0
REDIS_CACHE_DB=1

# Two-factor sign-in (Microsoft Authenticator). Required for every account.
TWO_FACTOR_ENABLED=true
TWO_FACTOR_CHALLENGE_TTL=300

# Quiz code emails go through the queue. "database" sends them in the
# background (needs the worker below); "sync" sends them while the page
# waits, which is only fine for a handful of candidates.
QUEUE_CONNECTION=database

# Where people open the site, used in the links in quiz emails. Leave out
# when it is the same address as APP_URL.
# FRONTEND_URL=https://exam.ecg.com.gh

# Email (Mailgun over SMTP). The password is the SMTP credential's password
# from Mailgun (Send > Sending > Domain settings > SMTP credentials). Use
# smtp.eu.mailgun.org for an EU-region account.
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.mailgun.org
MAIL_PORT=587
MAIL_USERNAME=<SMTP login, e.g. postmaster@mg.ecg.com.gh>
MAIL_PASSWORD=<SMTP password>
MAIL_FROM_ADDRESS=quizzes@mg.ecg.com.gh
MAIL_FROM_NAME="ECG Training Centre"
```

**The queue worker.** With `QUEUE_CONNECTION=database`, keep one worker
running on **one** app server, restarted if it stops (systemd or Supervisor),
for example:

```ini
# /etc/systemd/system/ecg-queue.service
[Unit]
Description=ECG exam system queue worker
After=network.target

[Service]
User=www-data
WorkingDirectory=/path/to/ecg-exam-system/backend
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=1 --max-time=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

Run `php artisan queue:restart` after each deployment so the worker loads the
new code. If the worker isn't running, code emails stay at "Sending" on the
quiz page.

**The scheduler.** Quiz attempts whose time runs out are submitted and marked
by `quiz:submit-expired`, scheduled every minute (for candidates who closed
the page or lost power). On **one** app server, add to the web user's crontab:

```cron
* * * * * cd /path/to/ecg-exam-system/backend && php artisan schedule:run >> /dev/null 2>&1
```

Without it, such an attempt is only submitted when the candidate next opens
the quiz.

**Mailgun domain.** The Mailgun sandbox only delivers to a few authorized
addresses. Before real candidates, verify ECG's sending domain in Mailgun
(DNS records added by whoever manages the domain) and use its SMTP login.

> **Never change `APP_KEY` on a live system.** It encrypts every user's
> authenticator secret. A new key makes all of them unreadable, so every
> person, Superadmins (IT) included, has to be reset with `user:reset-2fa` and
> enrol again. It also signs everyone out.

### Behind a load balancer (two or more app servers)

The app keeps nothing important on an app server, so any number of identical
copies can sit behind a load balancer. Every copy must have:

- **The same code version and the same `.env`**, above all the same `APP_KEY`
  (one key encrypts the cookies and authenticator secrets for every server).
- **The same database and the same Redis.** Sessions, the cache and the rate-limit
  counters live in Redis (`SESSION_DRIVER=redis`, `CACHE_STORE=redis`), so a user
  can land on any server and the limits count across all of them. With a
  per-server store (`file`), limits would multiply and people would be signed out.
- **`TRUSTED_PROXIES` set to the load balancers' addresses**, with the load
  balancer sending `X-Forwarded-For` and `X-Forwarded-Proto`. Otherwise every
  request appears to come from the load balancer: lockouts and rate limits would
  treat all users as one, and the audit log would record the wrong addresses.

Rate limits are counted per person wherever possible (signed-in user, email,
sign-in attempt), so an office or exam hall sharing one public IP doesn't block
itself. The per-IP limits are only flood ceilings; raise `TWO_FACTOR_IP_THROTTLE`
if a very large group signs in from one address at once.

Run migrations from **one** server only, and update the servers one at a time
(take one out of the load balancer, update, put it back) outside test days.

---

## 4. Deploy the backend

```bash
cd backend
php artisan down --retry=60

git pull                       # or copy the release in
composer install --no-dev --optimize-autoloader

php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

sudo systemctl reload php8.5-fpm   # your PHP-FPM service name may differ
php artisan up
```

The migrations in this release, in order:

| Migration | What it does | Reversible |
|---|---|---|
| `000027_replace_programs_with_job_roles` | Directorate → Job role → Subject structure; removes training programs, topics and cohorts | Structure yes, removed data no |
| `000028_remove_exams_and_candidates` | **Drops all exam, blueprint and attempt tables.** Changes every `candidate` into an `examiner` with status `inactive` and no job role | **No**: restore from the step 1 backup |
| `000029_add_query_indexes` | Adds 8 indexes on questions, audit log and question sets | Yes |
| `000030_add_session_version_to_users` | Adds `users.session_version`, used to sign out every device after a password or authenticator reset | Yes |
| `000031_remove_marks_from_questions` | Drops the marks column from questions; their values are lost | Column yes, values no: restore from the step 1 backup |
| `000032_delete_essay_questions` | **Deletes every essay (written-answer) question** with its versions and approvals; question sets that used one are renumbered, and a set left empty is removed. One audit log entry lists what was deleted | **No**: restore from the step 1 backup |
| `000033_create_webauthn_credentials_table` | Adds the passkeys table. Set `WEBAUTHN_RP_ID` in `.env` to the site's bare host name (e.g. `questions.ecg.com.gh`, no `https://` or port); passkeys only work over HTTPS | Yes |
| `000034_add_text_key_to_questions` | Adds `questions.text_key`, a fingerprint of each question's text used to refuse duplicates, and fills it in for existing questions. Duplicates already in the bank are left alone; only new ones are refused | Yes |
| `000035_rename_user_roles` | Renames the stored roles to the agreed names: `it-admin` → `superadmin` (Superadmin (IT)), `superadmin` → `moderator` (Exam Moderator), `admin` → `examiner` (Examiner). Permissions don't change | Yes |
| `000036_create_quiz_tables` | Adds the quiz tables: `quizzes`, `candidates`, `quiz_invitations`, `quiz_attempts`, `attempt_questions`. New tables only; nothing existing changes | Yes |
| `000037_add_candidate_sessions_to_quiz_invitations` | Candidate sign-in: adds `session_token_hash` and `last_signed_in_at` to `quiz_invitations`, and drops the unused `quiz_attempts.active_device_hash` | Yes |
| `000038_add_random_papers_to_quizzes` | A quiz can give each candidate a different paper: adds `question_mode` (existing quizzes stay `set`), `draw_counts` and `subject_id`, and makes `generated_set_id` optional | Yes (the set column stays optional) |

On a large `audit_logs` table, migration `000029` can take a minute while
MySQL builds the indexes; that's why the site is in maintenance mode.

After migrating, review the former candidates (Users page → filter
"Deactivated"). They can't sign in until a Superadmin (IT) gives each one a
directorate and reactivates them, or deletes them.

---

## 5. Build and publish the frontend

```bash
cd frontend
npm ci
```

(`npm run build` type-checks with the dependencies already declared in
`package.json` — no extra `@types/node` install is needed.)

Create `frontend/.env.production`:

```dotenv
VITE_API_BASE_URL=https://<your-backend-domain>/api/v1
VITE_APP_NAME="ECG Exam System"
```

```bash
npm run build        # type-checks, then writes the site into frontend/dist
```

Upload `frontend/dist/` to the web server that serves the frontend (replace
the old files completely). Make sure the server sends `index.html` for any
unknown path, so links like `/question-sets/12` work on refresh.

**The web server must send the security headers.** `index.html` doesn't carry
them any more; during development the Vite server adds them (`securityHeaders`
in `frontend/vite.config.ts`), but in production nothing does unless the web
server is told to. Without them the site loses its protection against
clickjacking and injected scripts. For nginx, inside the frontend's `server`
block:

```nginx
add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'sha256-Z2/iFzh9VMlVkEOar1f/oSHWwQk3ve1qk/C2WdsC4Xk='; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data: https://cdn.jsdelivr.net; connect-src 'self' https:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), interest-cohort=()" always;

location / {
    try_files $uri /index.html;
}
```

Keep these values identical to `securityHeaders` in `vite.config.ts`. The
`sha256-…` value allows the one inline script in `index.html`; if that script
changes, the hash in both places must change with it, or the page won't load.
Check with your browser's developer tools (Network → the page → Response
headers) that all five headers arrive.

### First Superadmin (IT) (new installations only)

The database seeder only creates demo accounts on local and test machines; it
does nothing in production. On a fresh server, create the first Superadmin (IT)
interactively (the password is typed, never left in shell history):

```bash
cd backend
php artisan user:create-superadmin
```

After that, a Superadmin (IT) adds further Superadmins (IT), exam moderators
and examiners from the Users page (the command still works, and asks before
creating another Superadmin). The new account must change its temporary
password and link Microsoft Authenticator at first sign-in. Nobody can change
their own role, so there is always someone left to manage accounts.

> **Upgrading an existing server:** migration `000035` renames the stored roles
> (it-admin → superadmin, superadmin → moderator, admin → examiner).
> Permissions don't change, but everyone is shown under the new names.

The frontend's address must be listed in `SANCTUM_STATEFUL_DOMAINS` and
`CORS_ALLOWED_ORIGINS` in `backend/.env`, or sign-in will fail.

---

## 6. Tell people what to expect

- **Everyone is signed out once.** Their sessions were in MySQL and are now in
  Redis; old ones aren't carried over. They just sign in again.
- **First sign-in after this release asks everyone to link Microsoft
  Authenticator** (scan a QR code, enter the 6-digit code). After that, every
  sign-in asks for a code from the app.
- If someone loses their phone, a Superadmin (IT) uses **Users → ⋯ → Reset
  authenticator**, and they enrol again at their next sign-in.

---

## 7. Check it worked

Work through these on the live site:

1. **Sign in** as a Superadmin (IT): password, then authenticator code. The console
   dashboard opens.
2. **Sessions are in Redis:**
   ```bash
   redis-cli -a '<password>' -n 0 --scan --pattern '*session*' | head
   ```
   One key per signed-in browser.
3. **Organisation cache works:** open **Directorates**, then:
   ```bash
   redis-cli -a '<password>' -n 1 --scan --pattern '*organisation.tree*'
   ```
   One key. Add a job role and reload the page: it appears immediately (the
   cache is rebuilt on every change).
4. **Resets sign out other devices:** sign in as a test user in a second
   browser. As Superadmin (IT), reset that user's password. In the second browser,
   click anything: it's sent back to sign-in with *"You were signed out
   because your password or authenticator was reset."*
5. **Indexes are in place:**
   ```sql
   SHOW INDEX FROM questions WHERE Key_name LIKE 'questions_%status%';
   SHOW INDEX FROM audit_logs WHERE Key_name LIKE 'audit_logs_%created%';
   ```
6. **Roles behave:** an examiner sees only questions they wrote; an exam moderator sees
   their directorate's, can approve or reject, and can draw question sets.

---

## 8. If something goes wrong

| Problem | Fix |
|---|---|
| Nobody can stay signed in | Check Redis is running and `REDIS_PASSWORD` matches `requirepass`. To fall back temporarily: `SESSION_DRIVER=database`, then `php artisan config:cache` |
| Sign-in fails with a CSRF or 419 error | The frontend's domain is missing from `SANCTUM_STATEFUL_DOMAINS`, or the site isn't on HTTPS |
| Directorates or job roles look out of date | Someone edited the database directly (which skips the automatic cache refresh). Run `php artisan cache:clear` |
| The only Superadmin (IT) is locked out | `php artisan user:unlock <email>` |
| The only Superadmin (IT) lost their phone | `php artisan user:reset-2fa <email>`, then they enrol again |
| Need to undo the indexes or session versions | `php artisan migrate:rollback --step=2` |
| Need exam data or candidates back | Not possible by rollback: restore the step 1 `mysqldump` |

Both break-glass commands are recorded in the activity log.

---

## 9. Keeping it healthy

- **Audit log growth.** Every sign-in, failed attempt and change adds a row.
  The indexes keep it fast, but plan to archive rows older than a year or two
  (export, then delete) once it reaches millions of rows.
- **Redis memory.** Check `info memory` now and then; raise `maxmemory` if it
  gets near the limit.
- **Backups.** Keep the nightly MySQL dump. Redis needs no backup of its own:
  losing it only signs people out and empties the cache, which rebuilds itself.
- **Direct database edits** (fixing a row by hand) bypass the automatic cache
  refresh; follow them with `php artisan cache:clear`.
