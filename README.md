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
| `src/Event` | The event bus: the envelope of an event, the outbox (`EventRecorder`), the two transports, the queue metrics and the relay worker `outbox:relay`. |
| `src/Configuration` | The variables that the container start checks. |
| `src/Schema` | The migrations of the tables that the kernel owns. One table for each migration. |
| `src/Health`, `src/Problem` | `GET /v1/health` and the RFC 9457 error responses. |
| `src/Database`, `src/Migration` | The connection (MySQL or PostgreSQL, selected by `DATABASE_URL`) and the migrations at start. |
| `public/index.php`, `bin/kernel` | Worker script for FrankenPHP and the console (`vendor/bin/kernel kernel:migrate`). |
| `docker/` | The image `kernel-base`. The package `oxid-nova/platform` builds the runtime image on it. |
| `tests/container-dump.php` | Writes the service container for the dead-code gate (`extra.oxid-nova.container-dump`). |

The integration tests need a database and RabbitMQ. `DATABASE_URL` selects the database (`.env.dist`); run
them on MySQL and on PostgreSQL. `AMQP_URL` is the broker for the tests of the RabbitMQ transport.
`bin/dev-databases.sh up` in the repository `oxid-nova/docs` starts all three.

```sh
export AMQP_URL=amqp://nova:nova@127.0.0.1:5672/%2f
DATABASE_URL=mysql://nova:nova@127.0.0.1:3306/nova ./bin/pre-commit-check.sh --full
DATABASE_URL=postgresql://nova:nova@127.0.0.1:5432/nova ./bin/pre-commit-check.sh --full
```

## Events

A state change and its event are saved in one database transaction (architecture document, section 17.2). A
module records an event through `OxidNova\KernelContracts\EventRecorder`; nothing publishes to the broker
inside a request. A request with a method that can change state runs in one transaction, which also holds
the audit entry.

`MESSENGER_TRANSPORT_DSN` selects the transport, with no code change:

| DSN | Where the event waits | Worker |
| --- | --------------------- | ------ |
| `doctrine://default` (default) | `kernel_messages`, the table of the Doctrine transport of Symfony Messenger | none yet |
| `amqp://…`, `amqps://…` | `kernel_outbox`, then RabbitMQ | `vendor/bin/kernel outbox:relay`, one container or more |

No worker consumes the events yet: delivery to merchant applications is a later version. `GET /v1/health`
shows `queue.lag_seconds` (the age of the oldest event that did not leave the database) and
`queue.rate_per_minute` (the events of the last 60 seconds).

## Migrations

Several nodes can start at the same time: `kernel:migrate` holds a database lock, so one node migrates and
the others wait. Each migration since version 0.4.0 creates or changes one table, because MySQL cannot roll
a schema statement back.

Repair of the first migration (`Version20261216100001`, five tables) after a failure in the middle on MySQL:
the migration is not in `kernel_migration_versions`, and some of the tables `kernel_clients`,
`kernel_tokens`, `kernel_plugins`, `kernel_idempotency_keys`, `kernel_audit_log` exist. They are empty,
because no runtime started. Drop those that exist and start the container again.

## Development

Docker is the only tool that the host needs.

```sh
./bin/pre-commit-check.sh --full          # all gates; must end with "Status: COMMITABLE" before every commit
./bin/pre-commit-check.sh --gate=unit     # one gate: phpcs, phpstan, phpmd, suppressions, dead-code,
                                          # boundaries, gitleaks, unit, integration
```

The engineering rules are in `docs/_engeneering_requirements.md` of the repository `oxid-nova/docs`.
