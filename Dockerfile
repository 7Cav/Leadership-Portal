# Production image: PHP-FPM + nginx (serversideup/php), unprivileged, listening on 8080.
# One image runs all three roles — web, queue worker and scheduler — picked by the compose `command`.

# --- PHP dependencies (no dev packages, no scripts: artisan isn't there yet) ---
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs

# --- Front-end build (Tailwind scans vendor/ for the pagination views, so it comes after vendor) ---
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --ignore-scripts
COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN npm run build

# --- Developer console bridge (#834): node-pty is native, so it is built here, on the runtime's Debian, with a compiler
# the runtime never carries ---
FROM node:22-trixie-slim AS console-bridge
RUN apt-get update && apt-get install -y --no-install-recommends python3 make g++ && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY console-bridge/package.json console-bridge/package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund

# --- Runtime ---
FROM serversideup/php:8.4-fpm-nginx AS runtime

USER root
# gd draws the roll call result images the forum embeds (#641)
RUN install-php-extensions intl bcmath gd
# The developer console (#834): Node for its PTY bridge, the bridge as an s6 service beside nginx and PHP-FPM, and the
# nginx locations for its WebSocket and its internal calls.
COPY --from=console-bridge /usr/local/bin/node /usr/local/bin/node
COPY docker/s6/console-bridge /etc/s6-overlay/s6-rc.d/console-bridge
RUN touch /etc/s6-overlay/user-bundles.d/user/contents.d/console-bridge \
    && chmod +x /etc/s6-overlay/s6-rc.d/console-bridge/run
# Owned by root, though their directories are www-data's in this base image: a tab could still swap them and reload
# nginx. Closing that takes running the shell as its own user (open in the PR's security notes).
COPY docker/nginx/console.conf /etc/nginx/server-opts.d/console.conf
COPY docker/nginx/console-limits.conf /etc/nginx/conf.d/console-limits.conf
USER www-data

WORKDIR /var/www/html

COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build
# The bridge records every line before the shell runs it, and the shell runs as www-data, which owns /var/www/html (and
# so could rename and replace anything in it). The bridge therefore lives in /opt, root's, where a tab cannot swap the
# recorder s6 starts again; its copy in the app directory is removed.
USER root
COPY console-bridge/package.json console-bridge/package-lock.json /opt/console-bridge/
COPY console-bridge/src /opt/console-bridge/src
COPY --from=console-bridge /app/node_modules /opt/console-bridge/node_modules
RUN chmod -R go-w /opt/console-bridge && rm -rf ./console-bridge
USER www-data

RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi

ENV PHP_OPCACHE_ENABLE=1 \
    HEALTHCHECK_PATH=/up \
    LOG_CHANNEL=stderr
