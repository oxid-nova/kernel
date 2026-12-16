#!/bin/sh
# Start script of the platform runtime image.
#
#   server             apply the migrations, then start FrankenPHP in worker mode (default)
#   <other command>    run it, for example: vendor/bin/kernel <console command>
#
# A failed migration ends the script before the web server starts: the runtime has no degraded mode.
set -eu

if [ "$1" = "server" ]; then
    vendor/bin/kernel kernel:migrate
    exec frankenphp run --config /etc/caddy/Caddyfile
fi

exec "$@"
