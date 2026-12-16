# Changelog

All changes of `oxid-nova/kernel` that ship. Versions follow semantic versioning.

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
