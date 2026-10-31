# Security

## Data Protection

- Patient data is handled under healthcare data handling requirements; the
  application does not ship live patient data in source control or logs.
- Database connections use SSL/TLS when connecting to MySQL/MariaDB in
  production.
- Passwords are hashed using bcrypt with appropriate work factors.
- Session data is protected with secure cookie flags in production.

## Access Control

The app uses a role enum (`App\Enums\UserRole`) with four roles: Superadmin,
Moderator, Examiner and Member. Permissions are enforced through Laravel gates
and a `role` middleware:

- Superadmin (IT): full access, including user management and organisation
  structure (directorates, job roles, departments).
- Moderator: can manage quizzes, questions and question sets for their
  directorate; can manage users within it.
- Examiner: can author and review questions for their job role.
- Member: read-only access to their own candidate data.

There is no superuser gate bypass: every role is checked explicitly. See
`backend/app/Providers/AuthServiceProvider.php` and the policy classes under
`backend/app/Policies/`.

API endpoints are guarded by Sanctum stateful cookie sessions with CSRF protection.
Candidate endpoints live under `/api/v1/candidate/*` and are keyed on the
candidate session, not the request IP.

CORS origins are restricted to `CORS_ALLOWED_ORIGINS`. In production this should
be the public frontend hostname only.

2FA is enforced for the Superadmin (IT) account created by the local seeder;
the account is marked to require a password change at first sign-in and to
enrol an authenticator app.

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
