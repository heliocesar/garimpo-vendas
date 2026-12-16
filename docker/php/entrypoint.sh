#!/bin/sh
set -e

cd /var/www/html

mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache || true

if [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist --no-progress
fi

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

if [ -f .env ] && ! grep -q "^APP_KEY=base64:" .env; then
    php artisan key:generate --force --ansi || true
fi

wait_for_mysql() {
    if [ -z "${DB_HOST:-}" ]; then
        return 0
    fi

    echo "Aguardando MySQL em ${DB_HOST}:${DB_PORT:-3306}..."
    i=0
    while [ "$i" -lt 60 ]; do
        if php -r "try { new PDO('mysql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: '3306'), getenv('DB_USERNAME'), getenv('DB_PASSWORD')); exit(0);} catch (Throwable \$e) { exit(1); }"; then
            echo "MySQL pronto."
            return 0
        fi
        i=$((i + 1))
        sleep 2
    done

    echo "MySQL não respondeu a tempo; seguindo mesmo assim."
}

if [ "${WAIT_FOR_DB:-true}" = "true" ]; then
    wait_for_mysql
fi

exec "$@"
