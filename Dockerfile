# Production image: PHP-FPM + nginx (serversideup/php), unprivileged, listening on 8080.
# One image runs all three roles — web, queue worker and scheduler — picked by the compose `command`.

# --- PHP dependencies (no dev packages, no scripts: artisan isn't there yet) ---
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs

# --- Front-end build (Tailwind scans vendor/ for the pagination views, so it comes after vendor) ---
FROM node:22-alpine@sha256:83d923b3c7447fd998cbada9d918d67f64efc7375a104f4ce681f0e8cd496400 AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --ignore-scripts
COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN npm run build

# --- Runtime ---
FROM serversideup/php:8.4.29-fpm-nginx@sha256:e0f6a99c3a7b889f1544b1c76073bad748015890119e54b109999ce1793e181d AS runtime

USER root
# gd draws the roll call result images the forum embeds (#641)
RUN install-php-extensions intl bcmath gd
USER www-data

WORKDIR /var/www/html

COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi

ENV PHP_OPCACHE_ENABLE=1 \
    HEALTHCHECK_PATH=/up \
    LOG_CHANNEL=stderr

# The release this image is built from (the release tag), reported at /version. The release build passes it.
ARG PORTAL_VERSION=
ENV PORTAL_VERSION=${PORTAL_VERSION}
