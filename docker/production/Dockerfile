# Production images, built from the project root:
#   docker build -f docker/production/Dockerfile --target app -t ecg-exam-app .
#   docker build -f docker/production/Dockerfile --target web -t ecg-exam-web .
#
#   app  PHP-FPM with the backend code and its packages built in (also runs the
#        queue worker and the scheduler, with a different command)
#   web  nginx serving the built frontend and passing /api to the app
#
# Multi-stage: Node, Composer and the build tools are only used in the first
# stages and are not in the final images. No .env goes into an image: settings
# come from the server's environment when a container starts.

# ---- 1. Build the frontend ---------------------------------------------------
FROM node:22-alpine AS frontend
WORKDIR /app/frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build

# ---- 2. PHP-FPM with the extensions the app needs --------------------------------
FROM php:8.5-fpm-alpine AS php-base
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql redis zip bcmath intl gd opcache
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/zz-production.ini"
COPY docker/production/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-pool.conf

# ---- 3. Install the PHP packages (production only, no dev tools) ------------------
FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/backend
# Packages first (a cached layer while composer.lock is unchanged), code after.
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY backend/ ./
RUN composer dump-autoload --optimize --no-dev --no-interaction

# ---- 4. app: the backend, ready to run -----------------------------------------
FROM php-base AS app
WORKDIR /var/www/backend
COPY --from=vendor --chown=www-data:www-data /var/www/backend ./
COPY --chmod=755 docker/production/entrypoint.sh /usr/local/bin/entrypoint
# Windows line endings would break the script under Linux.
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
# Everything runs as the unprivileged web user, not root.
USER www-data
ENV PHP_FPM_MAX_CHILDREN=40
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---- 5. web: nginx with the built frontend -------------------------------------
FROM nginx:1.27-alpine AS web
COPY docker/production/nginx.conf.template /etc/nginx/templates/default.conf.template
COPY docker/production/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY --from=frontend /app/frontend/dist /usr/share/nginx/html
# Where nginx sends /api requests: the app container's PHP-FPM (host:port).
ENV APP_UPSTREAM=app:9000
EXPOSE 80
