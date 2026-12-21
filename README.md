# oxid-nova/kernel

Tier 1 of the commerce platform: API gateway, authentication, plugin registry, hook router, event bus adapter and DI container. No business logic.

## What is here

| Path | Content |
| ---- | ------- |
| `src/Kernel.php` | The kernel. It loads `config/services.php`, `config/routes.php` and the domain modules of the runtime. |
| `src/Module` | Finds the domain modules in the `composer.json` of the runtime, and registers the API operations that they implement. |
| `config/routes.php` | The routes: each operation of the OpenAPI file, with the controller of each implemented one. |
| `src/Api` | The operations of the contract in compiled form, idempotency keys, the controllers of the kernel operations (`KernelOperations`), and the controller that gives an operation to the adapter of a domain module (`ModuleOperationController`; 501 without an adapter). |
| `src/Auth` | Client registry, token endpoint, the authenticator, and the commands of the operator for a client (`client:create`, `client:disable`, `client:certificate`, `client:revoke-tokens`). |
| `src/Plugin`, `src/Audit` | The plugin registry with its state machine and lifecycle (enable, disable, uninstall), and the audit log with its export (`audit:export`, operation `exportAuditLog`). |
| `src/Maintenance` | The cleanup of expired tokens, old idempotency keys and old audit entries. The delivery worker runs it. |
| `src/Event` | The event bus: the envelope of an event, the outbox (`EventRecorder`), the two transports, the queue metrics, the relay worker `outbox:relay` and the two readers of the bus (`Bus`). |
| `src/Delivery` | The delivery of the events to the merchant applications: subscriptions, the delivery queue, the worker `events:deliver`, retries, dead events, cleanup and the delivery metrics. |
| `src/Secret` | The encryption of a secret in the database with `PLATFORM_SECRET_KEY`. |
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

| DSN | Where the event waits | Workers |
| --- | --------------------- | ------- |
| `doctrine://default` (default) | `kernel_messages`, the table of the Doctrine transport of Symfony Messenger | `events:deliver` |
| `amqp://…`, `amqps://…` | `kernel_outbox`, then RabbitMQ | `outbox:relay` and `events:deliver` |

`GET /v1/health` shows `queue.lag_seconds` (the age of the oldest event that did not leave the database) and
`queue.rate_per_minute` (the events of the last 60 seconds).

## Delivery to the merchant application

The platform sends each event to each enabled plugin that subscribes to it: a signed HTTP POST, the webhook
`eventDelivery` of the OpenAPI file. The transport makes no difference for the merchant application.

**Registration.** `POST /v1/plugins` takes the path for the events in `events_endpoint`, next to `base_url`.
The events are the `events` list of the manifest. The registration is refused with 422 when

- the manifest names an event that the contract does not have (`schemas/events` of `platform-contracts`),
- the manifest names events and the request has no `events_endpoint`,
- `base_url` does not start with `https://` (`http://` is permitted only with `PLATFORM_DEV_API_WITHOUT_MTLS=1`).

**Signing key.** The kernel makes a signing key for each registered plugin and saves it encrypted
(`sodium_crypto_secretbox` with `PLATFORM_SECRET_KEY`). No API response shows it. The operator reads it with

```sh
vendor/bin/kernel plugin:signing-key <plugin name>
```

The command always makes a new key, shows it one time and makes the old key invalid at once. The merchant
application checks each request: the header `X-Platform-Signature` is `sha256=` and the HMAC-SHA256 of the
request body in hexadecimal form; the key of the HMAC is the shown text.

**`PLATFORM_SECRET_KEY`** is required: 64 hexadecimal characters in lower case (`openssl rand -hex 32`). It is
a secret. All nodes and workers of an installation have the same value. Without the value of the moment
when a key was sealed, that signing key cannot be read: make a new one with `plugin:signing-key`.

**Worker.** `vendor/bin/kernel events:deliver` runs until it gets SIGTERM or SIGINT. One container or more.
It needs the three TLS variables: without them it starts only with `PLATFORM_DEV_API_WITHOUT_MTLS=1`.
It does three things, and a failure of one does not stop the other two:

1. It reads the bus (`kernel_messages`, or the RabbitMQ queue) and writes one row into `kernel_deliveries` for
   each plugin that gets the event. With RabbitMQ it also reads `kernel_messages`: the events from before a
   change of the transport are not lost. One worker reads the bus at a time (a database lock), so that
   the order of the events stays; each worker sends.
2. It sends the rows. Each plugin gets one event at a time, in the order of the bus. A plugin that does not
   answer does not delay another plugin. The request uses the platform certificate as client certificate
   (`PLATFORM_TLS_CERTIFICATE`, `PLATFORM_TLS_KEY`) and accepts a server certificate of the authority
   `PLATFORM_TLS_CLIENT_CA`.
3. Each minute it removes the rows that nothing needs.

| Rule | Value (provisional, owner decision 2026-12-18) |
| ---- | ----- |
| Accepted | a response with a status from 200 to 299 in 5 seconds |
| Retries | 8: after 10 s, 30 s, 1 min, 5 min, 10 min, 20 min, 30 min and 1 h; then the event is dead |
| A waiting event of a plugin that is not enabled | removed after 7 days |
| A processed row (`kernel_messages`, `kernel_outbox`, `kernel_deliveries`) | removed after 24 hours |

Delivery is at-least-once. The merchant application ignores an event ID that it processed before.

**Plugin states** (architecture document, section 9.6.2). `installed`: no event is kept. `disabled`: the
events of a subscription with `on_disabled: keep` (the default) wait and are sent after the next enable, in
order; those with `discard` are not kept, and the waiting ones are removed. `uninstalled`: the subscriptions
and the waiting events are removed. `GET /v1/plugins/{id}` shows the number of waiting events as `queued_events`.

A signing key that the worker cannot read with its `PLATFORM_SECRET_KEY` is a fault of the installation:
the event is not sent, loses no attempt and waits; the worker logs an error each 30 seconds.

**Dead events.** A dead event does not block the later events of its plugin. Nothing removes it.

```sh
vendor/bin/kernel events:dead                  # the list: delivery, plugin, event ID, attempts, last attempt
vendor/bin/kernel events:retry <delivery>      # sends it again, as the next event of its plugin
```

`GET /v1/health` shows `delivery.lag_seconds` (the age of the oldest event that an enabled plugin waits for)
and `delivery.dead_events`.

## Clients, audit log and cleanup

```sh
vendor/bin/kernel client:disable <client-id>                  # the client gets no token; its tokens are not valid
vendor/bin/kernel client:certificate <client-id> <file.pem>   # the old certificate is not accepted after this
vendor/bin/kernel client:revoke-tokens <client-id>            # the client stays active and gets a new token
vendor/bin/kernel audit:export [--since=<ISO 8601 time>] > audit.ndjson
```

- Each of the three client commands writes an entry of the audit log in the transaction of the change: the
  operation is the name of the command, the status is 0. No command enables a disabled client again.
- `GET /v1/audit-log` (scope `audit:read`) gives the same lines in pages of at most 500 entries; the response
  header `X-Next-Cursor` names the next page.
- The delivery worker removes, in batches of 1,000 rows: a token 24 hours after its end, an idempotency key
  24 hours after its request (after that time the same key is a new request), an audit entry after 400 days.
- `enablePlugin`, `disablePlugin` and `uninstallPlugin` accept `Idempotency-Key`. A request takes its key in its
  transaction: a second request with the key waits and then gets the first result.
- The web server refuses a request body above 1 MiB with status 413 (`docker/Caddyfile`).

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
