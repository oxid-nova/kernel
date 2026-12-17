# oxid-nova/kernel

Tier 1 of the commerce platform: API gateway, authentication, plugin registry, hook router, event bus adapter and DI container. No business logic.

## What is here

| Path | Content |
| ---- | ------- |
| `src/Kernel.php` | The kernel. It loads `config/services.php`, `config/routes.php` and the domain modules of the runtime. |
| `src/Module` | Finds the domain modules in the `composer.json` of the runtime. |
| `config/routes.php` | The routes: each operation of the OpenAPI file, with the controller of each implemented one. |
| `src/Api` | The operations of the contract in compiled form, idempotency keys, the 501 controller. |
| `src/Auth` | Client registry, token endpoint, the authenticator, the command `client:create`. |
| `src/Plugin`, `src/Audit` | The plugin registry with its state machine and lifecycle (enable, disable, uninstall), and the audit log. |
| `src/Schema` | The migrations of the tables that the kernel owns. |
| `src/Health`, `src/Problem` | `GET /v1/health` and the RFC 9457 error responses. |
| `src/Database`, `src/Migration` | The connection (MySQL or PostgreSQL, selected by `DATABASE_URL`) and the migrations at start. |
| `public/index.php`, `bin/kernel` | Worker script for FrankenPHP and the console (`vendor/bin/kernel kernel:migrate`). |
| `docker/` | The image `kernel-base`. The package `oxid-nova/platform` builds the runtime image on it. |
| `tests/container-dump.php` | Writes the service container for the dead-code gate (`extra.oxid-nova.container-dump`). |

The integration tests need a database. `DATABASE_URL` selects it (`.env.dist`); run them on MySQL and on
PostgreSQL. `bin/dev-databases.sh up` in the repository `oxid-nova/docs` starts both.

```sh
DATABASE_URL=mysql://nova:nova@127.0.0.1:3306/nova ./bin/pre-commit-check.sh --full
DATABASE_URL=postgresql://nova:nova@127.0.0.1:5432/nova ./bin/pre-commit-check.sh --full
```

## Development

Docker is the only tool that the host needs.

```sh
./bin/pre-commit-check.sh --full          # all gates; must end with "Status: COMMITABLE" before every commit
./bin/pre-commit-check.sh --gate=unit     # one gate: phpcs, phpstan, phpmd, suppressions, dead-code,
                                          # boundaries, gitleaks, unit, integration
```

The engineering rules are in `docs/_engeneering_requirements.md` of the repository `oxid-nova/docs`.
