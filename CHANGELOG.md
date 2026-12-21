# Changelog

All changes of `oxid-nova/kernel` that ship. Versions follow semantic versioning.

## 0.8.0 — unreleased

The kernel checks the parameters of a request against the contract (sprint 11;
`oxid-nova/platform-contracts` 1.6.0). No migration.

- Before the adapter of a module runs, the kernel checks the path and query parameters against the parameters
  that the contract declares for the operation (`Api\CheckedParameters`). A parameter that the contract refuses
  is a problem with the status 400 that names the parameter. A parameter that the contract does not name
  goes to the adapter as before.
- **Changed answer:** `exportAuditLog` answers 400, not 422, for a `limit`, `since` or `cursor` that is not
  valid. The contract declares 400 for the operation since 1.5.0.

## 0.7.0 — 2026-12-21

Domain modules implement operations of the public API (sprint 10; `oxid-nova/kernel-contracts` 0.3.0). No
migration.

- A module names an adapter (`KernelContracts\Api\ApiOperation`) for each operation that it implements
  (`Module::apiOperations()`). The kernel keeps the route, the certificate, the token, the scopes and the audit
  log of the operation, and gives the path and query parameters to the adapter. The result of the adapter
  becomes the JSON response or the problem details (400, 404).
- An operation without a controller of the kernel and without an adapter answers 501, as before.
- The start stops (`ModuleNotLoadable`) when a module names an operation of the kernel, an operation that the
  contract does not have, or an operation that another module names, and when the service that it names
  for an operation is missing or is not an `ApiOperation`.
- `Api\KernelOperations` has the controllers of the kernel. `Api\NotImplementedController` is removed.
- **Breaking for a module:** `Module` of `kernel-contracts` 0.3.0 has the new method `apiOperations()`.

## 0.6.0 — 2026-12-18

Hardening (sprint 09; `oxid-nova/platform-contracts` 1.5.0). Four migrations: three indexes and the column
`kernel_clients.disabled_at`. A node of 0.5.0 works on the migrated database (rolling update and rollback).
**A node of 0.5.0 does not read `disabled_at`:** it accepts a client that `client:disable` disabled. Disable a
client only when each node has 0.6.0, and after a rollback to 0.5.0 remove the client certificate from the
trust of the installation instead.

- **Changed behaviour:** `disablePlugin` answers 409 for the only enabled handler of a hook with failure mode
  "closed", as `uninstallPlugin` does (architecture document Draft 0.17, section 9.6.4 rule 6).
- **Changed behaviour:** the web server refuses a request body above 1 MiB with status 413 and problem details.
- `enablePlugin`, `disablePlugin` and `uninstallPlugin` accept the header `Idempotency-Key`. Two equal
  requests with one key at the same time have one effect: the second one waits and gets the first result
  (before: 422 or 500).
- Known limit of `exportAuditLog`: the cursor is the ID of the last entry. An entry of a request that ends
  after a later entry was exported is not in the next page. Export with a delay, or read again with `since`.
- New operation `exportAuditLog` (`GET /v1/audit-log`, scope `audit:read`) and new command `audit:export`:
  the audit log as NDJSON, oldest entry first.
- New commands `client:disable`, `client:certificate` and `client:revoke-tokens`. Each one writes an audit
  entry. A disabled client gets no token and its tokens are not valid, with the next request on each node.
- The delivery worker removes a token 24 hours after its end, an idempotency key 24 hours after its request,
  and an audit entry after 400 days, in batches of 1,000 rows.
- The entry points (`bin/kernel`, `public/index.php`) build the kernel with `Kernel::ofRuntimeContext()`; a
  context without a valid `APP_ENV` or `APP_DEBUG` stops the start.

## 0.5.0 — 2026-12-18

- Delivery of the events to the merchant applications (architecture document, sections 9.6 and 17;
  `oxid-nova/platform-contracts` 1.4.0). The platform sends each event to each enabled plugin that subscribes
  to it, as a signed HTTP POST (webhook `eventDelivery`), with each transport.
- New worker `vendor/bin/kernel events:deliver`: it reads the bus, sends the events and removes the rows that
  nothing needs. **Each installation must run it** (one container or more), also with the database transport.
  It does not start without the three TLS variables (exception: `PLATFORM_DEV_API_WITHOUT_MTLS=1`). With
  several workers, one reads the bus at a time, and each one sends.
- `POST /v1/plugins` takes `events_endpoint`, the path for the events, next to `base_url`. A manifest with
  events and no `events_endpoint`, or with an event that the contract does not have, answers 422.
- **`base_url` must start with `https://`.** The registration answers 422 for another scheme. `http://` is
  permitted only with `PLATFORM_DEV_API_WITHOUT_MTLS=1`. The worker sends the platform certificate as
  client certificate and accepts a server certificate of the authority `PLATFORM_TLS_CLIENT_CA`.
- Each registered plugin gets a signing key. The header `X-Platform-Signature` of a delivery is `sha256=` and
  the HMAC-SHA256 of the body. `vendor/bin/kernel plugin:signing-key <plugin name>` makes a new key and shows
  it one time.
- **New required variable `PLATFORM_SECRET_KEY`** (64 hexadecimal characters in lower case, for example from
  `openssl rand -hex 32`). The signing keys are encrypted with it. The runtime does not start without it. All
  nodes and workers have the same value. Do not change it: a key that was sealed with another value cannot
  be read.
- One event at a time for each plugin, in the order of the bus; a response in 5 seconds; 8 retries from 10
  seconds to 1 hour, then the event is dead. `events:dead` lists the dead events, `events:retry <delivery>`
  sends one again. The values are provisional.
- A disabled plugin: the events of a `keep` subscription wait, at most 7 days, and are sent after the enable.
  The events of a `discard` subscription are not kept. An uninstall removes subscriptions and waiting events.
  `GET /v1/plugins/{id}` shows `queued_events`.
- Processed rows of `kernel_messages`, `kernel_outbox` and `kernel_deliveries` are removed after 24 hours.
- `GET /v1/health` shows `delivery.lag_seconds` and `delivery.dead_events`.
- With RabbitMQ, the worker also reads `kernel_messages`: the events from before a change of the transport
  are delivered.
- Schema: new tables `kernel_subscriptions` and `kernel_deliveries`; new columns `events_endpoint` and
  `signing_key` of `kernel_plugins`; one index for the unprocessed rows of `kernel_messages` and of
  `kernel_outbox`. The column `kernel_plugins.client_id` is removed (release 0.4.0 stopped to write it).

Upgrade from 0.4.0:

1. Set `PLATFORM_SECRET_KEY` for the runtime and for each worker.
2. Start a container with the command `vendor/bin/kernel events:deliver`.
3. A plugin that was registered before this version has no subscription and no signing key: it gets no
   event. Uninstall it and register it again with `events_endpoint`.
4. The new schema keeps each column that 0.4.0 writes. After a rollback to the image of 0.4.0, the events that
   wait for a delivery stay in the database.

## 0.4.0 — 2026-12-17

- Event bus with outbox (architecture document, section 17). A module records an event through
  `EventRecorder` (`oxid-nova/kernel-contracts` 0.2.0). The event is saved in the database transaction of its
  state change, with one statement, and nothing publishes to the broker inside a request.
- The first event: each accepted state change of a plugin records `plugin.state_changed@1`, also the
  registration (`none` → `installed`) and the uninstall (→ `uninstalled`). `changed_by` is the client.
- `MESSENGER_TRANSPORT_DSN` selects the transport. `doctrine://default` (the default): the event waits in
  `kernel_messages`, the table of the Doctrine transport of Symfony Messenger. `amqp://` or `amqps://`: the
  event waits in `kernel_outbox`, and the relay worker `vendor/bin/kernel outbox:relay` publishes it to
  RabbitMQ and marks the row as sent, after the broker confirmed the message. Another transport stops the start.
- No worker consumes the events yet, and no processed message is removed: both come with the delivery to
  merchant applications.
- `GET /v1/health` shows `queue.transport`, `queue.lag_seconds` and `queue.rate_per_minute`. One statement.
- **New required variable `PLATFORM_INSTANCE_ID`** (1 to 64 characters of letters, digits, `.`, `_`, `-`).
  Each event carries it as `source`. The runtime does not start without it.
- A request with a method that can change state runs in one database transaction. The audit entry of a
  successful change is part of it: no state change without its record (section 9.6.4 rule 8). A refused or
  failed request changes nothing and keeps its audit entry.
- `kernel:migrate` holds a database lock: several nodes can start at the same time on an empty database.
  Each new migration changes one table. The README describes the repair of the first migration.
- Uninstall: the guard locks the enabled plugins until the transaction ends. Two requests cannot uninstall the
  two last handlers of a closed hook at the same time.
- Registration: a `name` of more than 190 or a `version` of more than 64 characters answers 422 (before: 500).
  A hook registration with a `failure_mode` that the platform does not use for the hook answers 422 (before:
  the mode was ignored).
- A plugin has no owner: `kernel_plugins.client_id` is not written any more. The column stays, without a
  value, until the next release, so that a rolling update and a rollback to 0.3.0 work.
- `.env.dist` names every variable that the code and the image read; a test compares them.
- The base image has the PHP extensions `amqp` and `pcntl`. The package uses the tools image `tools-3`.
- Requires `oxid-nova/platform-contracts` 1.3.0.
- The relay worker reads the outbox table with the isolation level "read committed". With the default level
  of MySQL a state change ended in a deadlock while the worker published (found by the container test).
- The queue metrics read the first entry of an index on each engine. With 100,000 waiting events the health
  request took about 20 ms on PostgreSQL (found by the benchmark of the runtime image).

## 0.3.0 — 2026-12-17

- Plugin lifecycle on a live system (architecture document, section 9.6): `POST /v1/plugins/{pluginId}/enable`,
  `POST /v1/plugins/{pluginId}/disable` and `DELETE /v1/plugins/{pluginId}`. The state machine
  (`installed`, `enabled`, `disabled`) is the only way to change a state. A change that it refuses answers 409.
- Uninstall is refused (409) while the plugin is the only enabled handler of a hook with failure mode "closed".
  The four payment hooks are always closed; `checkout.cart.validate` and `checkout.order.before_place` have the
  mode of the registration; each other hook is open.
- Credentials follow the state: `client:create … --plugin=<plugin name>` creates the client of a merchant
  module. It gets a token, and its tokens are valid, only while a plugin of that name is enabled. Uninstall
  removes the client and its tokens. Such a client cannot hold the scope `plugins:write`.
- No registry cache: the token query reads the state of the plugin. A change is effective on each node with the
  next request and adds no query to a request.
- Optimistic concurrency: a plugin has a revision. A write of a plugin that changed after it was read answers 409.
- Audit log: an entry names the plugin of the call (`plugin_id`), so each state change has its record.
- Requires `oxid-nova/platform-contracts` 1.2.0, which declares the responses 409 and 404 of the plugin
  operations.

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
