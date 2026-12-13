# Durable approval timeout execution (ADR-014)

[Documentation home](README.md)

Timeout policies are evaluated by the domain and processed through durable application services.

## Responsibilities

- `ApprovalTimeoutRegistrar`: inside the same transaction as request submission/approval, inserts an immutable schedule for each ACTIVE stage and cancels pending actions when a stage closes.
- `approval_timeout_actions`: records frozen schedules (`PENDING`, `ENQUEUED`, `EXECUTED`, `CANCELLED`). `ENQUEUED` means durably committed to outbox; it does **not** mean external delivery succeeded.
- `ApprovalTimeoutProcessor`: scans due actions, locks the parent approval request, verifies the published workflow version, uses `TimeoutPlanner`, commits outbox intents for `REMIND` and `ESCALATE`, and commits `EXPIRED` state for deadlines. When the worker is late, `EXPIRE` wins over older reminders.
- `ApprovalTimeoutDeliveryWorker`: leases just timeout outbox messages (not unrelated domain events), sends through host-bound reminder/escalation adapters **outside the database transaction**, retries with exponential backoff, and records terminal failure in `failed_at`.

## Setup

1. Install the package and register its provider as described in [installation](installation.md).
2. Run `php artisan migrate` to add `approval_timeout_actions` and outbox lease metadata.
3. Resolve the application service through the package provider; do not manually assemble its dependencies.
4. Register a real `TimeoutReminderSender` implementation in the **host application**. No implicit permissive sender is supplied:

```php
$this->app->bind(
    \Tetranyble\Approval\Application\Port\Out\TimeoutReminderSender::class,
    \App\Approval\Notifications\MyReminderSender::class,
);
```

5. For an escalation action with `handler_key: NOTIFY_SUPERVISOR`, implement `TimeoutEscalationHandler::key()` with the same value, and register it in the host container:

```php
$this->app->tag([
    \App\Approval\Escalation\NotifySupervisor::class,
], 'approval.timeout.escalation');
```

The host `WorkflowCompiler` must additionally allowlist this key when compiling workflows (`registeredEscalationHandlers: ['NOTIFY_SUPERVISOR']`). A handler may send notifications or invoke an **authorized** application command, but must not bypass assignment, SoD or delegation controls.

6. Enable package-managed schedules as described in [events and scheduling](approval-events-and-scheduling.md), or use the following manual schedules in the host’s `routes/console.php` (not both):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('approval:timeouts:process --limit=100')
    ->everyMinute()->withoutOverlapping();
Schedule::command('approval:timeouts:deliver --limit=100')
    ->everyMinute()->withoutOverlapping();
```

On a multi-node deployment, use `onOneServer()` **only** when the cache driver supports shared atomic locks. The commands remain idempotent under parallel execution via the parent approval row lock and outbox leases, but distributed scheduling reduces contention.

Run a Laravel scheduler worker (`php artisan schedule:work`) or the usual system cron triggering `schedule:run` each minute. The package does not install a daemon, configure mail recipients or start the scheduler automatically.

## Verification

Run PHPUnit commands from a package checkout with its development dependencies installed; run Artisan commands from the host application.

```bash
php artisan migrate
vendor/bin/phpunit --filter=ApprovalTimeoutExecutionTest
vendor/bin/phpunit --filter=ApprovalApplicationServiceTest
vendor/bin/phpunit --filter=ApprovalFactoryTest
vendor/bin/phpunit --testsuite Unit
php scripts/check-autoload.php
```

Integration tests use `RefreshDatabase`; configure a disposable testing database. The host must provide the usual Testbench or application test database configuration. Execute the integration suite on the selected database engine before release.

## Guarantees and limits

- **Exactly-once planning/enqueueing**, provided all adapters use the same DB transaction and parent `approvals` row lock. **At-least-once external delivery**: if a worker crashes after sending but before acknowledging, the lease expires and the message may be delivered again. Host notification/escalation gateways must consume the provided stable `idempotencyKey` (or implement an equivalent effect-level deduplication store).
- `ApprovalTimeoutDeliveryWorker` skips queued notifications when the approval stage is already terminal at its preflight read. There remains a small race between that read and external send; it cannot be fully prevented without coordinating the external provider.
- `failed_at` identifies dead-letter outbox messages after the configured maximum attempts. There is **no automatic dead-letter redrive or dashboard** in the timeout subsystem; operations should monitor failures and redrive only after diagnosis.
- Reminder recipient resolution is a host responsibility. Escalation **does not automatically reassign approvers**; an escalation handler must use a separately authorized workflow if reassignment is required.
- The `approval:timeouts:deliver` command requires a registered reminder sender; otherwise container resolution fails rather than silently losing messages.

## Domain boundaries

The timeout policy and planner stay free of Eloquent. `ApprovalTimeoutProcessor` belongs to the application layer. `EloquentApprovalTimeoutActionRepository` and `EloquentTimeoutDeliveryOutbox` are infrastructure adapters.
