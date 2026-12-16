#!/bin/sh
# Health check of the platform runtime container.
#
#   platform-healthcheck live     the web server answers (liveness)
#   platform-healthcheck ready    the runtime also reports the status "healthy" (readiness)
set -eu

exec php -r '
$body = @file_get_contents("http://127.0.0.1:8080/v1/health");
if ($body === false) {
    exit(1);
}
if ($argv[1] === "live") {
    exit(0);
}
$health = json_decode($body, true);
exit(is_array($health) && ($health["status"] ?? null) === "healthy" ? 0 : 1);
' "$1"
