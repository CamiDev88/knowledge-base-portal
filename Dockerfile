# syntax=docker/dockerfile:1

# Nothing but Docker is needed to build or run this application: PHP, Composer
# and Node all live in these stages, never on the host.

# ---- Front-end assets -------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js postcss.config.js tailwind.config.js ./
# Tailwind scans the Blade templates to decide which utilities to emit.
COPY resources ./resources

RUN npm run build

# ---- PHP dependencies (production) ------------------------------------------
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --prefer-dist \
        --no-interaction

COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

# ---- Shared PHP runtime -----------------------------------------------------
FROM php:8.4-fpm-alpine AS base

# pcntl is not optional: the Reverb server and the queue worker both handle
# signals, which is how they shut down cleanly when the container stops.
RUN apk add --no-cache postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql opcache pcntl \
    && apk del postgresql-dev \
    && apk add --no-cache libpq

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-portal.ini

WORKDIR /var/www/html

# Configuration comes from the container environment, never from a committed
# file. phpdotenv still warns on every boot when .env is absent, so an empty
# one keeps the logs and test output clean without supplying any values.
RUN touch .env

# ---- Application ------------------------------------------------------------
FROM base AS app

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
COPY docker/entrypoint.sh /usr/local/bin/entrypoint

# nginx serves the static files out of this directory, shared with the web
# container through the portal_public volume. Creating it here, owned by
# www-data, means a fresh volume inherits that ownership and the entrypoint
# can publish into it. See docker/entrypoint.sh for why it is published at
# every start rather than baked into the web image.
RUN mkdir -p /srv/public \
    && chown www-data:www-data /srv/public \
    && chmod +x /usr/local/bin/entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---- Web server -------------------------------------------------------------
FROM nginx:alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

# The document root is deliberately empty in this image. nginx serves whatever
# the running app container publishes into the shared portal_public volume when
# it starts, and hands .php to that container over FastCGI.
#
# Copying public/ in here instead is the obvious thing to do and it is a trap:
# the hashed filenames in public/build/manifest.json are only valid for the
# build that produced them, so rebuilding one image without the other leaves
# the app rendering a manifest that names files this server does not have, and
# every stylesheet 404s. Sharing one directory makes that impossible.
#
# Owned by uid 82 (www-data in both images) because Docker takes a new volume's
# ownership from whichever container mounts it first. If this directory stayed
# root-owned, starting the web container first would leave the app container
# unable to publish into it — a crash loop that depends on start order.
RUN mkdir -p /var/www/html/public \
    && chown 82:82 /var/www/html/public

# ---- Development / CI toolbox ----------------------------------------------
# Same runtime as production but with dev dependencies, so the test suite,
# Pint and PHPStan can all be run without installing PHP locally:
#   docker compose run --rm tools php artisan test
FROM base AS dev

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize \
    && chown -R www-data:www-data storage bootstrap/cache

CMD ["php", "artisan", "test"]
