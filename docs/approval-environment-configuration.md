# Approval package environment configuration

[Documentation home](README.md)

All package-specific environment keys are declared in `config/approval.php` with their defaults. For visibility, `.env.example` lists the same keys. You do not need to set an environment variable to use its default.

## Runtime

| Key | Default | `config('approval...')` |
| --- | --- | --- |
| `APPROVAL_PERSISTENCE_CONNECTION` | `null` (Laravel's `database.default`) | `persistence_connection` |
| `APPROVAL_CATALOG_ENABLED` | `false` | `catalog.enabled` |
| `APPROVAL_CATALOG_ACTOR_ID` | `system:approval-seed` | `catalog.actor_id` |
| `APPROVAL_HTTP_ENABLED` | `false` | `http.enabled` |
| `APPROVAL_WORKFLOW_ADMIN_ENABLED` | `false` | `http.workflow_administration_enabled` |
| `APPROVAL_DELEGATION_ADMIN_ENABLED` | `false` | `http.delegation_administration_enabled` |
| `APPROVAL_HTTP_PREFIX` | `api/approvals` | `http.prefix` |
| `APPROVAL_HTTP_MIDDLEWARE` | `auth:api` | `http.middleware` (array) |
| `APPROVAL_GENERAL_OUTBOX_MAX_ATTEMPTS` | `8` | `general_outbox_max_attempts` |
| `APPROVAL_GENERAL_OUTBOX_RETRY_SECONDS` | `60` | `general_outbox_retry_seconds` |
| `APPROVAL_GENERAL_OUTBOX_LEASE_SECONDS` | `120` | `general_outbox_lease_seconds` |
| `APPROVAL_BUSINESS_EXECUTION_MAX_ATTEMPTS` | `8` | `business_execution_max_attempts` |
| `APPROVAL_BUSINESS_EXECUTION_RETRY_SECONDS` | `60` | `business_execution_retry_seconds` |
| `APPROVAL_BUSINESS_EXECUTION_LEASE_SECONDS` | `120` | `business_execution_lease_seconds` |
| `APPROVAL_TIMEOUT_DELIVERY_MAX_ATTEMPTS` | `6` | `timeout_delivery_max_attempts` |
| `APPROVAL_TIMEOUT_RETRY_SECONDS` | `60` | `timeout_retry_seconds` |
| `APPROVAL_TIMEOUT_LEASE_SECONDS` | `120` | `timeout_lease_seconds` |

`APPROVAL_HTTP_MIDDLEWARE` is a comma-separated list, for example `auth:sanctum,throttle:api`. An empty list falls back to `auth:api`. Use middleware appropriate to your application's authentication guard, and retain host authorization checks.

`APPROVAL_PERSISTENCE_CONNECTION` is **unset by default**, so Laravel uses `database.default` as configured by `DB_CONNECTION`. This avoids maintaining two conflicting default connection names. The approval schema and all approval adapters must use the same connection.

## Event bridge and scheduling

| Key | Default | `config('approval...')` |
| --- | --- | --- |
| `APPROVAL_LARAVEL_EVENTS_ENABLED` | `false` | `events.laravel_bridge_enabled` |
| `APPROVAL_LARAVEL_REMINDERS_ENABLED` | `false` | `events.laravel_reminders_enabled` |
| `APPROVAL_SCHEDULE_ENABLED` | `false` | `scheduler.enabled` |
| `APPROVAL_SCHEDULE_TIMEOUTS_PROCESS` | `true` | `scheduler.timeouts_process` |
| `APPROVAL_SCHEDULE_TIMEOUTS_DELIVER` | `true` | `scheduler.timeouts_deliver` |
| `APPROVAL_SCHEDULE_BUSINESS_EXECUTE` | `true` | `scheduler.business_execute` |
| `APPROVAL_SCHEDULE_OUTBOX_DISPATCH` | `true` | `scheduler.outbox_dispatch` |
| `APPROVAL_SCHEDULE_BATCH_LIMIT` | `100` | `scheduler.batch_limit` |
| `APPROVAL_SCHEDULE_OVERLAP_MINUTES` | `10` | `scheduler.overlap_minutes` |

Individual worker flags apply only if the scheduler master switch is enabled. The event bridge and reminder adapter require host listeners. Custom bound adapters take precedence. See [events and scheduling](approval-events-and-scheduling.md).

## Standalone package tests only

| Key | Default |
| --- | --- |
| `APPROVAL_TEST_ALLOW_EXTERNAL_DB` | `false` |
| `APPROVAL_TEST_DB_CONNECTION` | `sqlite` |
| `APPROVAL_TEST_DB_DATABASE` | `:memory:` |
| `APPROVAL_TEST_DB_HOST` | `127.0.0.1` |
| `APPROVAL_TEST_DB_PORT` | `3306`, or `5432` if `pgsql` |
| `APPROVAL_TEST_DB_USERNAME` | empty string |
| `APPROVAL_TEST_DB_PASSWORD` | empty string |

These test settings are listed under `approval.testing` for discoverability. The Testbench `tests/TestCase.php` reads them directly from the environment during test bootstrap, before the configuration is merged. It enforces disposable database naming for external database tests.

`APP_ENV` and `APP_DEBUG` are Laravel application settings, not package settings. They remain in the package's standalone test `.env.example`, but their authoritative configuration is Laravel's own `config/app.php`.

In a deployed Laravel application, prefer `config('approval...')` in source code. Access `env()` only from configuration files; this remains compatible with `php artisan config:cache`.

## Operational validation

Run `php artisan approval:diagnose --strict` after publishing configuration or rebuilding the config cache. Use `--workers` when the host manages all four worker schedules itself. General outbox retry attempts must be 1–100 and its initial retry interval 1–3600 seconds; business and timeout workers require positive retry values. All three delivery lease settings must be 10–3600 seconds. Schedule batch limits must be 1–1000 and overlap lock lifetimes 1–1440 minutes. These checks describe the existing worker and claim-adapter constraints; diagnostics do not change configuration automatically.

Batch leases start together; a lease must cover the full batch, not only the first external operation. Use a smaller batch for slow transports. See [production operations](production.md).
