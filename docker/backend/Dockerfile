# Backend image for local development (docker-compose.yml at the project root).
# PHP 8.5 with the extensions the app and its tests use; the code is mounted
# from ./backend, so changes show at once without rebuilding.
FROM php:8.5-cli

# Extensions via the widely used installer script (handles build deps).
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql redis zip bcmath intl gd opcache

# Keep compiled PHP in memory instead of reading and compiling every file on
# each request (slow through the Windows folder mount). Changed files are
# still picked up: their timestamps are checked every request.
RUN printf '%s\n' \
    'opcache.enable=1' \
    'opcache.enable_cli=1' \
    'opcache.validate_timestamps=1' \
    'opcache.revalidate_freq=0' \
    'opcache.memory_consumption=256' \
    'opcache.max_accelerated_files=20000' \
    'realpath_cache_size=4096K' \
    'realpath_cache_ttl=600' \
    > /usr/local/etc/php/conf.d/zz-dev-performance.ini

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/backend

EXPOSE 8000

# PHP's built-in web server with Laravel's router, started directly. Not
# `php artisan serve`: it starts this same server as a child process but
# passes it almost no environment variables, so the container's DB_*, REDIS_*
# and MAIL_* settings were lost and the app fell back to backend/.env (SQLite
# at a Windows path). Laravel's router expects to run from public/ (as
# artisan serve does). Four workers serve requests in parallel.
ENV PHP_CLI_SERVER_WORKERS=4
CMD ["sh", "-c", "cd public && exec php -S 0.0.0.0:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"]
