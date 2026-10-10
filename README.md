# ECG Training Centre — Question Bank & Examination System

A full-stack examination platform for the ECG Training Centre. Subject-matter experts author and review questions; approved content feeds exam generation; candidates sit timed exams and receive scored results.

## Quick start

**Backend**

```bash
cd backend
composer install
cp .env.example .env   # then edit DB_*, APP_URL, CORS_ALLOWED_ORIGINS, etc.
php artisan key:generate
php artisan migrate --seed
php artisan serve      # http://127.0.0.1:8000
```

Seeding creates the initial administrator:

```
it-admin@ecg-exam.local / password
```

**Frontend**

```bash
cd frontend
npm install
cp .env.example .env.local   # set VITE_API_BASE_URL to your backend
npm run dev                  # http://localhost:3000
```

## What it does

- **Question bank** — authors create questions in an organized taxonomy (directorate → department → job role; directorate → training program → subject → topic).
- **Versioning** — every edit creates an immutable snapshot; the question tracks its active version.
- **Review workflow** — questions move `draft → pending → approved / rejected`, with mandatory reviewer comments on rejection and a full audit trail.
- **Exam generation** — build exams from approved questions only, with blueprint validation and frozen question-version snapshots so later edits never change a generated exam.
- **Exam delivery** — candidates take timed exams in the browser; objective questions are auto-graded (answer key hidden), essays await manual review; results are pass/fail against a pass mark.
- **Cohort-based access** — candidates see only exams assigned to their cohort or open to everyone on the program.

## Tech stack

| Layer | Technology |
| --- | --- |
| Backend | Laravel 12 (PHP 8.2+), Sanctum 4, Eloquent |
| Database | MySQL 8.0+ / MariaDB 10.5+ (SQLite supported for dev and tests) |
| Cache / queues | Redis 7 (optional; file/sync for local dev) |
| Frontend | React 18, TypeScript, Vite 5, React Router 6, TanStack Query 5 |
| Forms & validation | React Hook Form + Zod |
| UI | Tailwind CSS 3 + SAPUI5 Web Components (Fiori-style controls) |
| Testing | PHPUnit (backend), Vitest + Testing Library (frontend) |

Pinned versions: [`requirements.md`](requirements.md) (prose + verification commands) and [`requirements.txt`](requirements.txt) (plain name==version pins).

## Prerequisites

- **PHP 8.2+** with `mbstring`, `bcmath`, `openssl`, `pdo_mysql`, `curl`, `dom`, `fileinfo`, `xml`, `zip` (plus `pdo_sqlite`/`sqlite3` for tests).
- **Composer 2.x**
- **Node.js 20 LTS** (18+ minimum) with npm 9+
- **MySQL 8.0+** or MariaDB 10.5+, *or* SQLite for zero-install dev
- **Redis 7+** (optional locally)

> **Windows note:** if editing `php.ini` needs admin rights, set `PHP_INI_SCAN_DIR` to this repo's `tools/php-ini` before running PHP/Composer/artisan. See [TROUBLESHOOTING.md](TROUBLESHOOTING.md).

## Project structure

```
backend/          Laravel 12 REST API — auth, business logic, data
frontend/         React 18 + TypeScript SPA — staff portal + candidate exam portal
docs/             API reference (docs/api-reference.md), ERD (docs/erd.mmd)
```

## Verification

```bash
# Backend
cd backend
./vendor/bin/pint --test    # code style
php artisan test            # 75 tests / 259 assertions

# Frontend
cd frontend
npm run lint                # ESLint
npx tsc -b                  # type-check
npm run test                # Vitest — 24 tests / 6 files
```

## Roles

Four roles enforced server-side by Laravel policies and mirrored in the frontend:

| Role | Scope |
| --- | --- |
| `it-admin` | Organisation-wide — users, directorates, questions, exams, cohorts |
| `superadmin` | Approves questions (own directorate), manages everything |
| `admin` | Authors questions and exams within own directorate |
| `candidate` | Takes exams, views own results |

## Documentation

- [API reference](docs/api-reference.md)
- [Entity-relationship diagram](docs/erd.mmd)
- [Requirements & pinned dependencies](requirements.md)
- [Troubleshooting](TROUBLESHOOTING.md)
- [Production hardening notes](README.md#production-hardening) (in this file below)

---

## Production hardening

Before going live, verify the following.

**Backend (`backend/.env`)**

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain.com`
2. `APP_KEY` generated once and kept secret.
3. Strong, unique `DB_PASSWORD`; never `root`.
4. `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`.
5. `SESSION_DOMAIN=.your-domain.com` when frontend and backend are on different subdomains.
6. `CORS_ALLOWED_ORIGINS` — exact origins, no wildcards, no `localhost`.
7. `SANCTUM_STATEFUL_DOMAINS` — only frontend hostnames that should receive cookie auth.
8. `TRUSTED_PROXIES` — CIDRs of your reverse proxy.
9. `BCRYPT_ROUNDS=12` minimum.
10. Deploy pipeline runs `php artisan config:cache`, `route:cache`, `view:cache`.

**Frontend**

Serve the `dist/` build behind HTTPS with the same security headers as `index.html`, plus `Cache-Control` immutability on hashed assets.
