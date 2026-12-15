#!/bin/sh
set -eu

keys=storage/app/private/.local-keys
if [ "${1:-}" = 'php-fpm' ]; then
    php -r 'exit(PHP_VERSION === "8.5.7" ? 0 : 1);'
    mkdir -p bootstrap/cache storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

    if [ ! -s "$keys" ]; then
        (umask 077; php -r 'for ($i = 0; $i < 3; $i++) echo base64_encode(random_bytes(32)), PHP_EOL;' > "$keys.tmp")
        mv "$keys.tmp" "$keys"
    fi
fi

if [ -s "$keys" ]; then
    export APP_KEY="${APP_KEY:-base64:$(sed -n 1p "$keys")}"
    export AUTH_JWT_KEY="${AUTH_JWT_KEY:-$(sed -n 2p "$keys")}"
    export WEBHOOK_DEMO_SECRET="${WEBHOOK_DEMO_SECRET:-$(sed -n 3p "$keys")}"
fi

if [ "${1:-}" = 'php-fpm' ]; then
    composer install --no-interaction --prefer-dist --no-progress
    php artisan migrate --force --no-interaction
    chown -R www-data:www-data bootstrap/cache storage
fi

exec docker-php-entrypoint "$@"
