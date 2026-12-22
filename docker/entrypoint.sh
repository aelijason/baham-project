#!/bin/sh
set -eu

# Only a clean development checkout may be mounted. Never load an owner's .env.
for file in /app/.env /app/.env.*; do
    case "$file" in /app/.env.example|/app/.env.hosting.example) continue ;; esac
    if [ "$file" = /app/.env.testing ] && [ -f "$file" ] && [ ! -L "$file" ] && [ "$(cat "$file")" = '# Non-secret test configuration is provided by phpunit.xml and tests/bootstrap.php.' ]; then
        continue
    fi
    if [ -e "$file" ] || [ -L "$file" ]; then
        echo 'Refusing to run: this checkout has a local environment file. Use a separate clean checkout.' >&2
        exit 1
    fi
done
for file in /app/database/*.sqlite /app/database/*.sqlite3 /app/database/*.sqlite-*; do
    if [ -e "$file" ] || [ -L "$file" ]; then
        echo 'Refusing to run: this checkout contains a local SQLite database. Use a separate clean checkout.' >&2
        exit 1
    fi
done
mkdir -p /var/lib/baham /app/storage/app/private /app/storage/app/public \
    /app/storage/framework/cache/data /app/storage/framework/sessions /app/storage/framework/views \
    /app/storage/logs /app/bootstrap/cache
if [ ! -f /var/lib/baham/key ]; then
    umask 077
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > /var/lib/baham/key
fi
export APP_KEY="$(cat /var/lib/baham/key)"
export APP_ENV=local APP_DEBUG=false APP_URL="http://127.0.0.1:${BAHAM_APP_PORT:-18000}"
export DB_CONNECTION=sqlite DB_DATABASE=/var/lib/baham/baham.sqlite DB_URL=
# Laravel treats a set MAIL_URL as a transport override, even when it is empty.
unset MAIL_URL MAIL_USERNAME MAIL_PASSWORD
export MAIL_MAILER=smtp MAIL_HOST=mailpit MAIL_PORT=1025 MAIL_SCHEME=smtp
export FILESYSTEM_DISK=local SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database
export IDENTITY_ACCOUNTS_ENABLED=true IDENTITY_PREVIEW_ENABLED=false
export IDENTITY_REAL_VERIFICATION_ENABLED=false IDENTITY_PRODUCTION_ADMIN_REVIEW_ENABLED=false IDENTITY_DATA_LIFECYCLE_READY=false
export SYNTHETIC_VERIFICATION_ENABLED=false IMAGE_PROTOTYPE_PREVIEW_ENABLED=false

case "${1:-serve}" in
    setup)
        composer install --no-interaction --prefer-dist
        npm ci
        [ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"
        php artisan migrate --force
        npm run build
        ;;
    serve)
        [ -f vendor/autoload.php ] && [ -f "$DB_DATABASE" ] || { echo 'Run docker compose run --rm app setup first.' >&2; exit 1; }
        exec php artisan serve --host=0.0.0.0 --port=8000
        ;;
    vite)
        [ -x node_modules/.bin/vite ] || { echo 'Run docker compose run --rm app setup first.' >&2; exit 1; }
        export BAHAM_VITE_ORIGIN="http://127.0.0.1:${BAHAM_VITE_PORT:-15173}"
        exec npm run dev -- --host 0.0.0.0 --port "${BAHAM_VITE_PORT:-15173}" --strictPort
        ;;
    test)
        exec env -u APP_ENV -u MAIL_MAILER -u SESSION_DRIVER -u CACHE_STORE -u QUEUE_CONNECTION \
            -u DB_CONNECTION -u DB_DATABASE -u DB_URL -u IDENTITY_ACCOUNTS_ENABLED \
            -u IDENTITY_PREVIEW_ENABLED -u SYNTHETIC_VERIFICATION_ENABLED \
            -u IMAGE_PROTOTYPE_PREVIEW_ENABLED php artisan test
        ;;
    *) exec "$@" ;;
esac
