#!/bin/sh
set -eu

if [ -z "${APP_SECRET:-}" ]; then
    APP_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"
    export APP_SECRET
fi

exec docker-php-entrypoint "$@"
