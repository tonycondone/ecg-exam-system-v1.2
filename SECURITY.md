# Security

## Data Protection

- The personal data this system processes, the services it is sent to, and the
  retention periods are described in [PRIVACY.md](PRIVACY.md).
- This is an examination and recruitment system. It does not model patient or
  health records, and no production data belongs in source control or logs.
- Database connections use SSL/TLS when connecting to MySQL/MariaDB in
  production.
- Passwords are hashed using bcrypt with appropriate work factors.
- Session data is protected with secure cookie flags in production.

## Access Control

The app uses a role enum (`App\Enums\UserRole`) with five values: Superadmin
(IT), Exam Moderator, Examiner, Invigilator and Candidate. Candidate is a legacy
value kept for reference; quiz candidates are not user accounts and no account
can be created as or changed into Candidate. Permissions are enforced through
Laravel gates and a `role` middleware:

- Superadmin (IT): accounts and organisation structure (directorates, job roles,
  departments); does not see question content.
- Exam Moderator: reviews and manages questions, question sets and quizzes for
  their own directorate.
- Examiner: authors questions for their own directorate and sees only their own
  questions.
- Invigilator: runs quizzes in the exam lab across directorates; no question
  content and no quiz setup.

There is no superuser gate bypass: every role is checked explicitly. See
`backend/app/Providers/AuthServiceProvider.php` and the policy classes under
`backend/app/Policies/`.

API endpoints are guarded by Sanctum stateful cookie sessions with CSRF protection.
Candidate endpoints live under `/api/v1/candidate/*` and are keyed on the
candidate session, not the request IP.

CORS origins are restricted to `CORS_ALLOWED_ORIGINS`. In production this should
be the public frontend hostname only.

Two-factor authentication is required for every staff account by default
(`TWO_FACTOR_ENABLED=true`): an authenticator app (TOTP) or a registered passkey.
A new or reset account is marked to replace its temporary password and enrol a
second factor at first sign-in.

## Security Headers

The Vite dev and preview servers serve security headers on the frontend origin
(`frontend/vite.config.ts` and `frontend/vite.config.js`):

- `Content-Security-Policy`: `default-src 'self'; script-src 'self' 'sha256-...'
  'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:;
  font-src 'self' data: https://cdn.jsdelivr.net; connect-src 'self' https:;
  frame-ancestors 'none'; base-uri 'self'; form-action 'self'`
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(),
  interest-cohort=()`

These headers are served by the Vite servers, not embedded in the built HTML.
For production, the edge server (nginx in the `deploy/` draft) is the expected
place to enforce the same response headers and TLS settings.

## Dependency Security

- Backend dependencies are audited with `composer audit`.
- PHP extensions are reviewed for known vulnerabilities; the minimum PHP version
  exists partly to avoid known PHP2Shell-class flaws (CVE-2026-109618/109619,
  fixed in PHP 8.2.35 / 8.3.36 / 8.4.27).
- Node.js dependencies are kept up to date; `npm audit` is available locally.

## Reporting Issues

If you discover a security vulnerability, please contact the team directly rather
than publicly disclosing it. The team will assess the issue and provide a fix
in a timely manner.
