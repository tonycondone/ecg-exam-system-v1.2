# ECG Training Centre Question Bank & Examination System - Backend

A Laravel 11 (PHP 8.2+) API backend for a question bank and examination
system, covering directorates, job roles, training programs, question
authoring with a versioned approval workflow, exam blueprint-driven
generation, and candidate exam attempts.

## How this was built

Every file in this project was **hand-written** directly with file-creation
tools, matching what `composer create-project laravel/laravel` plus
`laravel/sanctum` would normally scaffold, then extended with the domain
model described below. **No PHP, Composer, or MySQL commands were run** -
this environment does not have PHP, Composer, or MySQL installed, so
nothing here has been executed, migrated, or tested at runtime. The code is
written to be correct against Laravel 11 conventions and ready to run as
soon as those tools are available (see "Getting started" below).

## Deviation from the original specification

The spec's `roles` table (`directorate_id`, `name`, `description`,
`status`) was intended to represent an **organisational/exam category**
(e.g. "Power Systems Engineer") - completely distinct from the `users.role`
RBAC enum column (`it-admin`, `admin`, `superadmin`, `candidate`). Keeping
a table literally named `roles` alongside a `users.role` column is a
naming collision that the design review flagged as ambiguous and likely to
cause confusion in code (`$user->role` vs. `Role::find()` meaning two
unrelated things).

**Resolution:** the table was renamed to **`job_roles`**, with Eloquent
model `App\Models\JobRole`. All foreign keys that the spec described as
`job_role_id` (on `questions`, `generated_sets`, etc.) point at
`job_roles.id`. The public API route path is still exposed as
`/directorates/{directorate}/roles` to match the spec's endpoint naming,
even though the underlying table/model is `job_roles` / `JobRole`. This is
documented again as a PHPDoc comment at the top of
`database/migrations/2024_01_01_000004_create_job_roles_table.php`.

## What was built

### Database (`database/migrations/`)
19 migrations, applied in dependency order (directorates → users → cache
tables → job_roles → training_programs → subjects → topics → questions →
question_versions → questions.current_version_id (added after
question_versions exists, to break what would otherwise be a circular FK)
→ approvals → generated_sets → generated_set_questions → exams →
exam_blueprints → exam_questions → exam_attempts → attempt_answers →
audit_logs).

Design notes baked into migration comments:
- `job_roles` rename (see above).
- `questions.current_version_id` is added in its own migration after
  `question_versions` exists, instead of inside the `questions` migration,
  to avoid a circular foreign key dependency at creation time.
- `exam_questions` and `generated_set_questions` are **frozen snapshots**:
  they store the specific `question_version_id` that was active at
  generation time, so editing/re-approving a question later never
  retroactively changes an exam/set that already exists.
- Foreign keys use `restrictOnDelete()` for reference data that must not
  be silently orphaned (e.g. a question's directorate/subject/topic) and
  `cascadeOnDelete()`/`nullOnDelete()` where cascading or nulling is safe
  (e.g. deleting a question cascades its versions; deleting a user doesn't
  delete their directorate).
- Indexes added on all foreign keys plus `status` columns used for
  filtering (questions, exams, users, directorates, etc.).

### Enums (`app/Enums/`)
PHP 8.1+ backed enums: `UserRole`, `QuestionStatus`, `QuestionType`,
`Difficulty`, `ApprovalDecision`, `ExamStatus`, `AttemptStatus`,
`AttemptResult`. Used as Eloquent attribute casts throughout.

### Models (`app/Models/`)
15 Eloquent models, one per table, with `$fillable`, enum casts, and all
`belongsTo`/`hasMany`/`hasOne` relationships described in the schema.

### Policies (`app/Policies/`)
`QuestionPolicy`, `ExamPolicy`, `ExamBlueprintPolicy`, `UserPolicy`,
`DirectoratePolicy`, registered in `app/Providers/AuthServiceProvider.php`.
Notably: `QuestionPolicy::approve()`/`reject()` are restricted to
`superadmin` **and** scoped so a superadmin may only decide on questions
within their own directorate. `UserPolicy::create()` is restricted to
`it-admin` only.

### Services (`app/Services/`)
- **`QuestionService`**: `create()`, `update()` (always creates a new
  `question_versions` row), `submit()` (draft → pending), `approve()`
  and `reject()` (write an `Approval` row + audit log, require a comment
  on reject via `RejectQuestionRequest`).
- **`ExamGenerationService`**: `validateBlueprint()` (checks the approved
  pool per subject/difficulty distribution and returns itemised
  shortfalls), `generateFromBlueprint()` (random selection wrapped in a
  `DB::transaction()` with `lockForUpdate()` row locks on the candidate
  question rows to prevent two concurrent generations from racing on the
  same pool - documented in the class docblock), `generateQuestionSet()`
  (ad-hoc N-question sets by job role).
- **`AuditLogService`**: static `log($user, $action, $model, $old, $new)`
  helper that captures IP/user agent from the current request.

### Form Requests (`app/Http/Requests/`)
`StoreQuestionRequest`, `UpdateQuestionRequest`, `RejectQuestionRequest`
(comment required), `StoreUserRequest`, `StoreExamBlueprintRequest`,
`GenerateQuestionSetRequest`, `SubmitAnswerRequest`, `LoginRequest`.

### API Resources (`app/Http/Resources/`)
`UserResource`, `QuestionResource` (embeds current version),
`QuestionVersionResource`, `ExamResource`, `ExamAttemptResource`,
`AuditLogResource`.

### Controllers (`app/Http/Controllers/Api/`)
Thin controllers delegating to services/policies: `AuthController`,
`UserController`, `DirectorateController`, `RoleController` (job roles,
nested under directorates), `ProgramController`, `SubjectController`,
`TopicController`, `QuestionController`, `QuestionSetController`,
`ExamBlueprintController`, `ExamController`, `AttemptController`. All
responses use the standard envelope:
```json
{"success": true, "data": {...}, "message": "..."}
{"success": false, "message": "...", "errors": {...}}
```

### Routes (`routes/api.php`)
Everything under `/api/v1`. Only `POST /login` is public (throttled
`throttle:5,1`, i.e. 5 attempts/minute, to slow brute force attempts).
Every other route requires `auth:sanctum`. Examples:
`POST /api/v1/questions/{id}/approve`,
`POST /api/v1/exam-blueprints/{id}/generate`,
`POST /api/v1/attempts/{id}/submit`.

### Middleware / Sanctum
Laravel 11 has no `app/Http/Kernel.php`; middleware is registered in
`bootstrap/app.php` via `->withMiddleware()`, including `statefulApi()`
for Sanctum SPA cookie auth and a custom `role:` alias
(`App\Http\Middleware\RoleMiddleware`). `config/sanctum.php` configures
`SANCTUM_STATEFUL_DOMAINS` from `.env`.

### Security
- Passwords are hashed **automatically** via the `'password' => 'hashed'`
  Eloquent cast on `User` (Laravel 10+ feature). This means factories,
  seeders, and application code should NEVER call `Hash::make()` manually
  when setting `$user->password` — just assign the plain-text string and
  Eloquent will hash it before saving. Login code still uses
  `Hash::check()` correctly to verify against the stored hash.
- All data access goes through Eloquent/query builder with bound
  parameters; there is no raw SQL anywhere in the codebase.
- Login is rate limited (`throttle:5,1`) directly on the route, plus an
  additional named `login` rate limiter is defined in `bootstrap/app.php`
  keyed on `email|ip`.
- Global security headers (CSP, X-Frame-Options, HSTS over HTTPS,
  X-Content-Type-Options, Referrer-Policy, Permissions-Policy,
  Cross-Origin-Opener-Policy) are applied to every response via
  `App\Http\Middleware\SecurityHeaders`, which is registered globally in
  `bootstrap/app.php`.
- Sessions are encrypted by default (`SESSION_ENCRYPT=true`), and the
  `Secure` flag is auto-enabled in production environments.
- Trusted-proxy headers are configured so `Request::isSecure()` /
  `Request::ip()` report correctly behind a load balancer — set
  `TRUSTED_PROXIES` in `.env` to your proxy CIDRs (defaults to `*` if
  unset, which is acceptable only if the app has no direct public access).

### Other files
`composer.json` (laravel/framework ^11.0, laravel/sanctum ^4.0,
phpunit/phpunit, laravel/pint), `.env.example`, `config/sanctum.php`,
`config/database.php` (mysql connection + redis cache store),
`bootstrap/app.php` (Laravel 11 app bootstrap incl. exception-to-JSON
mapping for the standard envelope), `database/seeders/DatabaseSeeder.php`
(seeds one `it-admin` user + two directorates), and factories for
`User`, `Directorate`, `TrainingProgram`, `Subject`, `Topic`, `JobRole`,
`QuestionVersion`, and `Question`.

### Tests (`tests/Feature/`)
- `AuthTest.php` - login success/failure/inactive-account/validation,
  `me`, `logout`.
- `QuestionWorkflowTest.php` - admin creates + submits a question,
  superadmin (same directorate) approves it; reject path requires a
  comment; non-superadmin attempting to approve gets `403`; candidates
  cannot create questions.
- `ExamBlueprintValidationTest.php` - blueprint validation reports
  itemised shortfalls when the approved pool is insufficient, passes when
  sufficient, and generating from an insufficient blueprint returns `422`.

These use `RefreshDatabase`, `actingAs()`, and `postJson()`/`getJson()` per
standard Laravel testing conventions. **They have not been run** (no PHP
in this environment) but are written to execute correctly once
dependencies are installed.

## Getting started (once PHP/Composer/MySQL are available)

```bash
composer install
cp .env.example .env
php artisan key:generate
# Edit .env: set DB_* for your MySQL instance (and REDIS_* if using Redis
# as the cache store - config/cache.php defaults CACHE_STORE to redis).
php artisan migrate --seed
php artisan serve
```

Default seeded credentials: `it-admin@ecg-exam.local` / `password`.

To run the test suite (uses in-memory SQLite per `phpunit.xml`):

```bash
php artisan test
# or
./vendor/bin/phpunit
```

To run the code-style fixer (Laravel Pint - PSR-12 with Laravel conventions):

```bash
./vendor/bin/pint           # Automatically fix issues
./vendor/bin/pint --test    # Dry-run, report issues without fixing
```

## Production hardening checklist

Before deploying to production, verify the following in `.env` and
infrastructure:

1. **`APP_ENV=production`**, **`APP_DEBUG=false`**, **`APP_URL=https://...`**
2. **`APP_KEY`** is set (`php artisan key:generate` — only do this once per
   environment; rotating the key invalidates all existing signed URLs and
   encrypted sessions/cookies).
3. **`DB_PASSWORD`** is a strong, unique credential — never ship with root.
4. **`SESSION_SECURE_COOKIE=true`** (auto-enabled when `APP_ENV=production`)
   and **`SESSION_ENCRYPT=true`** (default since this build).
5. **`SESSION_DOMAIN`** set to your shared cookie domain if frontend and
   backend live on different subdomains (e.g. `.your-domain.com` with the
   leading dot).
6. **`CORS_ALLOWED_ORIGINS`** lists ONLY your real frontend origin(s), no
   wildcard, no localhost in production.
7. **`SANCTUM_STATEFUL_DOMAINS`** lists ONLY the origins that should get
   cookie auth (your SPA hostnames). Mobile/third-party clients using
   bearer tokens do not need to be listed here.
8. **`TRUSTED_PROXIES`** set to the CIDRs of your load balancer/reverse
   proxy (Cloudflare IPs, AWS ALB internal CIDR, Nginx proxy, etc.).
9. **`BCRYPT_ROUNDS=12`** minimum (higher is safer but slower — measure on
   your production CPU).
10. Run `php artisan config:cache`, `php artisan route:cache`, and
    `php artisan view:cache` as part of your deploy pipeline (never commit
    the cached files to Git).

## Known gaps / not implemented

- Cohorts are referenced only as a bare `cohort_id` integer on `exams`
  (per the spec's explicit note that cohort management isn't modelled
  yet).
- Essay-type question grading is manual: `AttemptController::submit()`
  leaves an attempt in `submitted` (not `graded`) status until a reviewer
  scores the ungraded essay answers and updates `marks_awarded`; there is
  no reviewer-grading endpoint yet.
- No email/password-reset flow, no queue jobs, no frontend - this is the
  API backend only.
