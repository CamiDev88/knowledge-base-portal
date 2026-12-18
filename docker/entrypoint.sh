#!/bin/sh
set -e

# This image runs three roles, chosen by the command it is given: the web
# application (php-fpm), the queue worker, and the Reverb WebSocket server.
# Only the web application prepares the installation, so the three cannot race
# each other to the migrations when they start together.

PUBLIC_VOLUME=/srv/public

# A missing APP_KEY would crash the app on first request. Generating one here
# keeps `docker compose up` working with no setup, at the cost of invalidating
# sessions whenever the container is recreated — set APP_KEY in .env to keep
# people logged in across restarts.
if [ -z "${APP_KEY}" ]; then
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
    export APP_KEY
    echo "[entrypoint] APP_KEY was empty; generated an ephemeral key for this container."
    echo "[entrypoint] Set APP_KEY in .env to keep sessions valid across restarts."
fi

# nginx serves the static files from a directory shared with this container
# instead of its own copy, because the hashed filenames in
# public/build/manifest.json are only valid for the build they came from.
# Publishing them here means the web server always serves the assets that
# belong to *this* image, even when it was not rebuilt alongside it.
#
# This runs before php-fpm starts, so by the time a page can render, the assets
# that page references are already in place.
publish_assets() {
    if [ ! -d "${PUBLIC_VOLUME}" ]; then
        return 0
    fi

    if [ ! -f public/build/manifest.json ]; then
        echo "[entrypoint] WARNING: public/build/manifest.json is missing, so this"
        echo "[entrypoint] image has no compiled CSS or JS and pages will render"
        echo "[entrypoint] unstyled. Rebuild with 'docker compose build app'."
    fi

    if [ ! -w "${PUBLIC_VOLUME}" ]; then
        echo "[entrypoint] ERROR: ${PUBLIC_VOLUME} is not writable by $(id -un) (uid $(id -u))."
        echo "[entrypoint] The shared portal_public volume belongs to another user, so"
        echo "[entrypoint] the compiled assets cannot be published and every page would"
        echo "[entrypoint] render unstyled. Recreate just that volume:"
        echo "[entrypoint]   docker compose stop app web"
        echo "[entrypoint]   docker volume rm knowledge-base-portal_portal_public"
        echo "[entrypoint]   # (run 'docker volume ls' if the project name differs)"
        echo "[entrypoint]   docker compose up -d"
        exit 1
    fi

    # Cleared first: stale hashed filenames would otherwise pile up forever.
    find "${PUBLIC_VOLUME}" -mindepth 1 -delete
    cp -R public/. "${PUBLIC_VOLUME}/"

    echo "[entrypoint] Published $(find "${PUBLIC_VOLUME}" -type f | wc -l | tr -d ' ') public files for the web server."
}

if [ "${1:-}" = "php-fpm" ]; then
    publish_assets

    echo "[entrypoint] Running database migrations..."
    php artisan migrate --force --no-interaction

    # Cached after the environment is final, so the values baked in are the
    # ones this container actually runs with.
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
else
    echo "[entrypoint] Worker role; the web container owns the migrations, the"
    echo "[entrypoint] configuration caches and the published assets."
fi

echo "[entrypoint] Ready."

exec "$@"
