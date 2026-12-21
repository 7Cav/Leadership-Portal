# Production image: PHP-FPM + nginx (serversideup/php), unprivileged, listening on 8080.
# One image runs all three roles — web, queue worker and scheduler — picked by the compose `command`.

# --- PHP dependencies (no dev packages, no scripts: artisan isn't there yet) ---
FROM composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f AS vendor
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
FROM serversideup/php:8.4.29-fpm-nginx@sha256:6e2e6118f08149679048461c40d1aed6e74a87cef8f003ca19f14bc1de404cd4 AS runtime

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
