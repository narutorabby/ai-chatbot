#!/bin/sh
set -eu

key_file=/app-state/application.key
if [ "${3:-}" = serve ] && [ -z "${APP_KEY:-}" ] && [ ! -s "$key_file" ]; then
    umask 077
    php -r 'echo "base64:", base64_encode(random_bytes(32)), PHP_EOL;' > "$key_file.tmp"
    mv "$key_file.tmp" "$key_file"
fi

if [ -z "${APP_KEY:-}" ] && [ -s "$key_file" ]; then
    export APP_KEY="$(cat "$key_file")"
fi

if [ "${3:-}" = serve ]; then
    php artisan migrate --force
fi

exec "$@"
