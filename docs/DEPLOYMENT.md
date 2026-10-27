# Production Deployment

Do not use `php artisan serve` in production. Follow the production runbook for
deployment, backups, and rollback.

## Production Checklist

- Set up MySQL 8.0+ or MariaDB 10.5+ database
- Install and configure Redis 7+ for cache and sessions
- Configure `SANCTUM_STATEFUL_DOMAINS` for production domains
- Update `CORS_ALLOWED_ORIGINS` to production frontend domain
- Set `PASSWORD_BREACH_CHECK=false` (or enable if desired)
- Run `php artisan key:generate` to set the application encryption key
- Run `php artisan migrate --production` to apply migrations
- Configure queue workers for background job processing
- Set up SSL/TLS certificates for HTTPS

## Backup Procedure

Daily database backups are recommended. Use `mysqldump` for MySQL or the
appropriate tool for your database system. Store backups in a separate location
from the production server.

## Rollback Procedure

If a deployment fails, use the following steps:

1. Restore the previous database backup
2. Roll back migrations if needed with `php artisan migrate:rollback`
3. Clear the configuration cache with `php artisan config:clear`
4. Restart the PHP-FPM service or PHP process

## Health Checks

After deployment, verify the application is running with:

```bash
curl -s -o /dev/null -w "%{http_code}" http://your-domain.com/up
```

A healthy response returns `200`.

## Environment Configuration

Ensure the `.env` file is local-shaped for the deployment environment. The
production `.env` should have appropriate database connections, cache store, and
Sanctum domain settings configured for production use.