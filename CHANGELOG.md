# Changelog

All changes of `oxid-nova/kernel` that ship. Versions follow semantic versioning.

## 0.2.0 — 2026-12-17

- Routes: the routes of the kernel are the operations of the OpenAPI file (`oxid-nova/platform-contracts`
  1.1.0). An operation that this version does not implement answers 501, behind the same authentication.
- Authentication: before each controller the kernel checks what the contract demands for the operation: the
  client certificate, the access token, the scopes. 401 without valid credentials, 403 without the scope.
- Client registry: the console command `client:create <client-id> <certificate.pem> --scope=…` creates an API
  client. The kernel stores the SHA-256 fingerprint of the certificate, not the certificate.
- `POST /v1/oauth/token` (`createToken`): client credentials without a secret. The certificate identifies the
  client; `client_id` must name the client that owns it. Opaque token; only its hash is stored. A token is
  valid for one hour (`PLATFORM_TOKEN_LIFETIME`, seconds; provisional) and only with the certificate of its client.
- Plugin registry: `POST /v1/plugins` (`registerPlugin`, state `installed`, `Idempotency-Key`),
  `GET /v1/plugins`, `GET /v1/plugins/{pluginId}`. A plugin belongs to the client that registers it.
- Audit log: one entry for each API call with request ID, client, token ID, operation and status. The response
  header `X-Request-Id` names the entry. An entry that cannot be written fails the request. The health check
  has no entry.
- First tables of the kernel: `kernel_clients`, `kernel_tokens`, `kernel_plugins`, `kernel_idempotency_keys`,
  `kernel_audit_log`.
- Image `kernel-base`: the API listens on port 8443 with mutual TLS (`PLATFORM_TLS_CERTIFICATE`,
  `PLATFORM_TLS_KEY`, `PLATFORM_TLS_CLIENT_CA`). A second listener on `127.0.0.1:8080` serves only
  `GET /v1/health` for the container health check. Without the three files the runtime does not start, unless
  `PLATFORM_DEV_API_WITHOUT_MTLS=1` is set (development only; it gives no way around authentication).
- Health: a worker computes the state of the migrations one time.

## 0.1.0 — 2026-12-16

- The kernel boots: a Symfony kernel with one service container for the kernel and the domain modules.
- Domain modules: each package `oxid-nova/domain-*` that the `composer.json` of the runtime requires is loaded.
  It names its module class in `extra.oxid-nova.module`. A module that cannot be loaded stops the boot. All
  domain packages of a runtime must have one version.
- `GET /v1/health` (`getHealth`): `status`, `kernel_version`, `domain_version`, `api_versions`. The status is
  `unhealthy` when the database does not answer or a migration is not applied. `domain_version` is absent in a
  runtime without a domain module.
- Errors are RFC 9457 problem details (`application/problem+json`), without internals in the body or the log.
- Database: MySQL 8.4 or later and PostgreSQL 16 or later. The scheme of `DATABASE_URL` selects the engine;
  each other engine, MariaDB also, stops the start. The connection is checked before each request.
- Migrations: the console command `kernel:migrate` checks the database server and applies the migrations of
  the domain modules. A migration runs in a transaction on PostgreSQL and without one on MySQL.
- Entry points: `public/index.php` (FrankenPHP worker script) and `bin/kernel` (console).
- The image `kernel-base` (`docker/`): FrankenPHP in worker mode, port 8080, user 10001, start script that
  applies the migrations before the web server starts, health check script. Worker limits are configuration:
  `FRANKENPHP_LOOP_MAX` (500), `PHP_MEMORY_LIMIT` (256M), `PLATFORM_WORKER_COUNT` (0 = two for each CPU core).
  The values are provisional.
