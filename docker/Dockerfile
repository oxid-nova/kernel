# kernel-base: the base image of the platform runtime image (architecture, section 8).
# FrankenPHP in worker mode, the PHP extensions of both database engines and of the RabbitMQ transport (amqp;
# pcntl lets a worker command end its work on the stop signal), Composer for the build of the
# runtime image, and the start script. It holds no application code: the runtime image adds its
# composer.json and installs the kernel and the domain modules.
FROM composer:2 AS composer
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_mysql pdo_pgsql intl opcache zip amqp pcntl \
    && apt-get update && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && groupadd --gid 10001 platform \
    && useradd --uid 10001 --gid 10001 --no-create-home --home-dir /tmp --shell /usr/sbin/nologin platform \
    && mkdir -p /app && chown platform:platform /app

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY Caddyfile Caddyfile.without-mtls /etc/caddy/
COPY php.ini /usr/local/etc/php/conf.d/platform.ini
COPY --chmod=0755 entrypoint.sh /usr/local/bin/platform-entrypoint
COPY --chmod=0755 healthcheck.sh /usr/local/bin/platform-healthcheck

# Worker limits: start values, provisional until the load test of open item O-06. Each one is configuration.
#   FRANKENPHP_LOOP_MAX      a worker restarts after this number of requests
#   PHP_MEMORY_LIMIT         memory limit of each worker
#   PLATFORM_WORKER_COUNT    number of workers; 0 = two for each CPU core
ENV APP_ENV=prod \
    APP_DEBUG=0 \
    FRANKENPHP_LOOP_MAX=500 \
    PHP_MEMORY_LIMIT=256M \
    PLATFORM_WORKER_COUNT=0 \
    HOME=/tmp \
    XDG_CONFIG_HOME=/tmp/caddy/config \
    XDG_DATA_HOME=/tmp/caddy/data \
    COMPOSER_HOME=/tmp/composer \
    COMPOSER_NO_INTERACTION=1

# The container runs as this user, and the deployment mounts the root file system read-only.
# Only /tmp is writable (a tmpfs of the deployment).
USER platform
WORKDIR /app
EXPOSE 8443

# Liveness. The deployment adds the readiness check: platform-healthcheck ready
HEALTHCHECK --interval=10s --timeout=3s --start-period=30s --retries=3 CMD ["platform-healthcheck", "live"]

ENTRYPOINT ["platform-entrypoint"]
CMD ["server"]
