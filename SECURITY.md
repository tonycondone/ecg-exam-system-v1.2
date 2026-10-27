# Security

## Data Protection

- Patient data is stored in compliance with healthcare data handling requirements
- Database connections use SSL/TLS when connecting to MySQL/MariaDB
- Passwords are hashed using bcrypt with appropriate work factors
- Session data is protected with secure cookie flags

## Access Control

- Role-based access control (RBAC) enforces permissions at the API level
- Sanctum guards API endpoints with stateful domains
- CORS origins are restricted to approved domains only

## Dependency Security

- Regular dependency audits with `composer audit`
- PHP extensions are reviewed for known vulnerabilities
- Node.js dependencies are kept up to date with `npm audit`

## Reporting Issues

If you discover a security vulnerability, please contact the team directly rather
 than publicly disclosing it. The team will assess the issue and provide a fix
 in a timely manner.