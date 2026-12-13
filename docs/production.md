# Production deployment and operations

[Documentation home](README.md)

This guide describes operational requirements, not a certification. Complete the release gates below before serving real approval traffic.

## Deployment checklist

- Pin a reviewed package release and compatible PHP/Laravel dependency set; run `composer audit` and the test suite.
- Configure a shared relational database and verify schema, constraints and transaction behavior on the selected driver. Use UTC consistently. Back up and rehearse migrations on a copy of production data.
- Bind every required host permission, runtime and workspace integration. Validate subjects against authoritative records; apply deny-by-default authorization for every operation, including retries.
- Keep HTTP and management routes disabled until authorization tests pass. Use TLS, appropriate authentication and rate limits, and never trust actor or workspace identifiers from clients.
- Register durable event listeners or a broker publisher, reminder sender, configured escalation handlers and approved business handlers. Keep their idempotency records in durable storage.
- Enable worker schedules only after their dependencies are available. Run a scheduler and any host notification queue workers under a process supervisor.
- Establish monitoring, backups, alerting, incident ownership and a recovery runbook. Do not expose diagnostic command output to public users.

## Configuration and deployment

Use the [configuration reference](approval-environment-configuration.md). Publish the configuration once and review subsequent changes rather than force-overwriting host settings. Rebuild Laravel configuration and route caches after flag changes.

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan approval:diagnose --strict
php artisan schedule:list
php artisan approval:status --json --fail-on-dead
```

Use the appropriate migration connection. Run these commands as part of a controlled deployment after reviewing their effects. If the host uses route closures incompatible with caching, use its established route deployment procedure instead. Restart long-running host workers after deploys.

## Scheduled workers

| Command | Responsibility |
| --- | --- |
| `approval:timeouts:process --limit=100` | Materialize due actions and enforce expiry |
| `approval:timeouts:deliver --limit=100` | Deliver reminders and escalation intents |
| `approval:business:execute --limit=100` | Project and execute authorized business actions |
| `approval:outbox:dispatch --limit=100` | Publish general lifecycle events |
| `approval:outbox:status` | Inspect general outbox counts; optional `--workspace` |
| `approval:outbox:redrive` | Audited recovery of dead general events |
| `approval:diagnose --json --strict` | Check configuration, schema, host bindings, listeners and package schedules |
| `approval:status --json --fail-on-dead` | Count pending work, overdue stages, expired leases and dead deliveries |

Choose package-managed scheduling or manual host schedules, not both. The package registers enabled workers every minute with overlap protection. A deployment still needs an operating system scheduler, e.g.:

```cron
* * * * * cd /srv/your-app && php artisan schedule:run >> /var/log/laravel-scheduler.log 2>&1
```

Replace paths with actual deployment paths and rotate logs. Alternatively supervise `php artisan schedule:work`. Use shared cache locks in multi-instance deployments. Claims for a batch are acquired together before any external call. Keep the **entire batch duration**, including acknowledgments, below the lease; reduce batch sizes if necessary. Lease expiry can permit concurrent retries of an unfinished delivery. Stable downstream idempotency is mandatory. Scheduler overlap locks do not replace database leases. Host queued listeners also need supervised Laravel queue workers; the package's Artisan processors are not a replacement for them.

## Delivery and failure recovery

The outbox is committed with approval state. External effects are at least once, not exactly once. A crash between remote success and local acknowledgment can repeat an operation. Deduplicate by the stable idempotency key; if an external service cannot deduplicate, use a durable reconciliation protocol before retrying uncertain effects.

General lifecycle events are ordered per request. A dead event blocks later general events for that request. Inspect status and logs, repair the underlying failure, then redrive only the affected event:

```bash
php artisan approval:outbox:status --workspace=workspace-001
php artisan approval:outbox:redrive workspace-001 01HZY0ZGNGK0KJEVSTQY8G6W24 \
  --operator=ops-admin --reason='Transport recovered'
```

The operator label is not authentication. Restrict shell access. The redrive command preserves the original event key and records the intervention. It does not redrive business execution or timeout dead letters. For those, establish a reviewed host recovery procedure; do not blindly reset delivery records or repeat uncertain payments.

## Monitor

Alert on scheduler failures, database availability, increasing pending/overdue counts, oldest outbox age, expired leases, dead letters, stalled sequential stages, and dead business execution records. Use `approval:status --json --fail-on-dead` for counts across all workers and `approval:outbox:status` for general delivery counts. These are point-in-time queries, not scheduler heartbeats, oldest-event age, or end-to-end delivery tests. Export those additional metrics through host monitoring. Monitor listener and notification queue failures separately. Do not log credentials, raw business facts, private subject data or sensitive actor details to shared sinks.

## Security and data integrity

- Approval and workflow IDs are public ULIDs, not access tokens. Enforce workspace and actor authorization on every read and write.
- Treat workflow publication, delegation grants and veto authority as privileged administrative capabilities; enforce least privilege and audit access.
- Preserve published definitions and their hashes; never modify approval tables through uncontrolled admin scripts.
- Restrict access to audit payloads and outbox messages. Define a retention policy consistent with legal and business obligations; do not purge undelivered events or data required to reconstitute in-flight approvals.
- Keep business execution separate from authorization. Check subject version and current business invariants before executing an approved operation. Handle changed facts through an explicit reauthorization process rather than silently substituting data.

## Upgrading

For a new installation, use the package migrations normally. For an existing embedded or previously released installation, compare migration history and schema first. The consolidated baseline contains one creation migration per table and no historical backfills. Do not rerun historical creation migrations or use `migrate:fresh` on a populated database. Plan an explicit upgrade for earlier schemas, verify public identifier uniqueness and pinned definitions, and rehearse rollback or restore on a disposable copy. Keep the previous compatible code and backups until recovery is verified.

## Release gates

Run [package tests](testing.md) plus host-specific tests on the actual database engine. Require successful independent-connection tests for competing votes, publish/retire races, grant/revoke races, command idempotency, rollback, outbox claims and expired leases. Exercise authorization revocation on replay and cross-workspace public identifiers. Confirm notification deduplication, scheduler recovery, and business-handler idempotency after interrupted delivery. Document observed results in the release notes; do not infer production guarantees from PHP lint or SQLite alone.

## Readiness checks

`approval:diagnose` is read-only and reports binding registration, not the correctness of host policies or handlers. It checks all 20 tables and selected critical columns, not the full constraint/index definition. Missing required bindings, missing tables and invalid settings return exit code 1. `--strict` additionally fails on warnings. For deployments running the four commands outside the package scheduler, use `--workers` to require their delivery bindings. Optional action listeners are informational because the host may implement equivalent notification routing in the lifecycle listener. Do not enable the optional event adapters when using custom transports unless their Laravel listeners are also registered.

`approval:status --workspace=workspace-001 --json --fail-on-dead` is for trusted operators only, not an HTTP health endpoint. Its counts are read from the configured primary database and may change between queries. Pending delivery counts include leased and delayed rows; due counts include rows with expired leases and may include events blocked by earlier general events. The `business_unprojected` count reports authorization events awaiting business projection. Use `--fail-on-dead` as an alerting signal only; an empty dead-letter queue does not establish scheduler liveness. Case-sensitive workspace comparisons depend on the database identifier collation described in [security hardening](security-hardening.md). Neither command sends notifications, runs handlers, changes state or reveals stored failure text.

When using a non-default approval connection, run migrations against that connection with Laravel's normal migration options (for example `php artisan migrate --database=approvals --force` when `approvals` is the configured connection name). The migrations intentionally do not override Laravel's selected connection.
