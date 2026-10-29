# Security

## Data Protection

- Patient data is handled under healthcare data handling requirements; the
  application does not ship live patient data in source control or logs.
- Database connections use SSL/TLS when connecting to MySQL/MariaDB in
  production.
- Passwords are hashed using bcrypt with appropriate work factors.
- Session data is protected with secure cookie flags in production.

## Access Control

- Role-based access control (RBAC) enforces permissions at the API level.
- Sanctum guards API endpoints with stateful domains and CSRF cookie sessions.
- CORS origins are restricted to approved domains only.
- 2FA is enforced for the Superadmin (IT) account created by the local seeder;
  the account is marked to require a password change at first sign-in and to
  enrol an authenticator app.

## Security Headers

The Vite dev and preview servers serve security headers on the frontend origin:

- `Content-Security-Policy`
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy`

These headers are served by the Vite servers, not embedded in the built HTML.
For production, the edge server (nginx in the `deploy/` draft) is the expected
place to enforce the same response headers and TLS settings.

## Dependency Security

- Backend dependencies are audited with `composer audit`.
- PHP extensions are reviewed for known vulnerabilities; the minimum PHP version
  exists partly to avoid known PHP2Shell-class flaws.
- Node.js dependencies are kept up to date; `npm audit` is available locally.

## Reporting Issues

If you discover a security vulnerability, please contact the team directly rather
than publicly disclosing it. The team will assess the issue and provide a fix
in a timely manner.
