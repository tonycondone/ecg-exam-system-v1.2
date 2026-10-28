#!/bin/sh
# Runs when an app container starts (PHP-FPM, queue worker or scheduler).
# The settings come from the container's environment; Laravel caches them
# once here so no request has to read them again.
set -e
cd /var/www/backend

php artisan config:cache
php artisan route:cache
php artisan event:cache

# Then the container's actual command (php-fpm, queue:work, schedule:work).
exec "$@"
