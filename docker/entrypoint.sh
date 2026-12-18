#!/bin/sh
# Start script of the platform runtime image.
#
#   server             apply the migrations, then start FrankenPHP in worker mode (default)
#   <other command>    run it, for example: vendor/bin/kernel <console command>
#                      The delivery worker (each transport) is: vendor/bin/kernel events:deliver
#                      The relay worker of the RabbitMQ transport is: vendor/bin/kernel outbox:relay
#
# The API needs mutual TLS. The deployment gives three files:
#   PLATFORM_TLS_CERTIFICATE, PLATFORM_TLS_KEY    certificate and key of the runtime
#   PLATFORM_TLS_CLIENT_CA                        certificate authority that signs the client certificates
# Without them the runtime does not start, unless PLATFORM_DEV_API_WITHOUT_MTLS=1 is set (development only).
#
# A failed migration ends the script before the web server starts: the runtime has no degraded mode.
set -eu

caddyfile() {
    if [ -n "${PLATFORM_TLS_CERTIFICATE:-}" ] && [ -n "${PLATFORM_TLS_KEY:-}" ] && [ -n "${PLATFORM_TLS_CLIENT_CA:-}" ]; then
        echo /etc/caddy/Caddyfile
        return
    fi
    if [ "${PLATFORM_DEV_API_WITHOUT_MTLS:-}" = "1" ]; then
        echo "WARNING: the API runs without mutual TLS (PLATFORM_DEV_API_WITHOUT_MTLS=1). Development only." >&2
        echo /etc/caddy/Caddyfile.without-mtls
        return
    fi
    echo "The API needs mutual TLS: set PLATFORM_TLS_CERTIFICATE, PLATFORM_TLS_KEY and PLATFORM_TLS_CLIENT_CA." >&2
    return 1
}

if [ "$1" = "server" ]; then
    CADDYFILE="$(caddyfile)"
    vendor/bin/kernel kernel:migrate
    exec frankenphp run --config "$CADDYFILE"
fi

exec "$@"
