# General Approval Outbox Dispatcher

[Documentation home](README.md)

## Scope and ownership

The general dispatcher publishes the **general approval lifecycle events** already written transactionally to `approval_outbox`. It does not perform business execution, send timeout reminders, or modify approval state.

- `ApprovalEventPersister` continues to append messages inside the approval aggregate's database transaction.
- `ApprovalGeneralOutboxDispatcher` claims **non-timeout** events and sends them via exactly **one** host-supplied `ApprovalEventPublisher` transport port.
- `ApprovalTimeoutDeliveryWorker` remains the sole owner of `APPROVAL_TIMEOUT*` notification events. The general dispatcher excludes those event types at the database query boundary and in its DTO validation.
- `ApprovalBusinessExecutionWorker` independently projects `REQUEST_AUTHORIZED` events; it does **not** filter on `approval_outbox.published_at`. Publishing a lifecycle event does not mark a business action executed.

**The publisher is a trusted internal integration boundary, not a public API serializer.** Event payloads may contain internal `request_id`, `decision_id` and other privileged data. The host must produce a separate, sanitized public contract when delivering webhooks to outside parties.

## Deployment

After installing the package and configuring the publisher, run these commands in your host application:

```bash
composer dump-autoload
php artisan migrate
php artisan approval:outbox:status
php artisan approval:outbox:dispatch --limit=100
```

Bind `Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher` to the host's **durable** message transport. The optional Laravel bridge supplies a default adapter when enabled; otherwise no publisher is registered. See [events and scheduling](approval-events-and-scheduling.md). Do not use a logging-only or no-op transport in production. The transport implementation must return successfully only when the broker/database has durably accepted the event. The adapter must deduplicate using `ApprovalOutboxEvent::idempotencyKey`.

Example registration in the host service provider (your implementation is responsible for durable publishing):

```php
$this->app->bind(
    \Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher::class,
    YourCompany\Integrations\ApprovalEventBrokerPublisher::class,
);
```

The host implements:

```php
public function publish(
    \Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent $event
): void;
```

A single publisher is intentional. Multiple downstream subscribers are the responsibility of the trusted broker/consumer system. Sending to several unrelated transports in one `publish()` call without their own durable delivery ledger creates partial-success replay problems.

## Scheduling

Enable package-managed scheduling, or register this manual schedule in the host application’s `routes/console.php` (not both):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('approval:outbox:dispatch --limit=100')
    ->everyMinute()
    ->withoutOverlapping();
```

Run `php artisan schedule:run` or use your normal Laravel scheduler deployment. You may run multiple workers for throughput; the database transaction and conditional lease token provide ownership. For production concurrency tests, use PostgreSQL or MySQL (SQLite does not model row-lock semantics).

Configuration in `config/approval.php`:

- `general_outbox_max_attempts`: number of delivery attempts before dead-letter (default 8).
- `general_outbox_retry_seconds`: initial exponential retry delay (default 60 seconds, capped at 3600).
- `general_outbox_lease_seconds`: time before another worker may reclaim a crashed worker's message (default 120 seconds).

Set the lease longer than your broker publish timeout. If the publish operation exceeds the lease, a second worker may publish the same event: consumers must deduplicate on its stable idempotency key.

## Delivery behavior and guarantees

1. Claims are acquired in a short database transaction with a `lock_token` and `locked_until`.
2. The broker is called **outside** the database transaction.
3. After durable acceptance, `published_at` and `delivery_outcome=SENT` are written conditionally on the same lease token.
4. Failures release the lease, record the error, and set `available_at` for backoff.
5. After the configured final attempt, `failed_at` records the dead-letter state.
6. Events for a **single request** are published in outbox insertion order. A pending, leased, or dead previous general event blocks its later siblings; other requests continue.
7. Timeout notifications are excluded from the ordering predicate and from general claiming, so the timeout worker does not block approval lifecycle publication.
8. **At-least-once** is the guarantee. A process crash after broker acceptance and before database acknowledgement may deliver the same event more than once. Exactly-once *external side effects* require idempotent subscribers.

No external calls are performed during approval transactions. No end-user notifications or external business actions are silently configured.

## Operations and recovery

```bash
php artisan approval:outbox:status
php artisan approval:outbox:status --workspace=workspace-001
php artisan approval:outbox:redrive workspace-001 01HZY0ZGNGK0KJEVSTQY8G6W24 \
  --operator=deployment-operator --reason='Recovered message broker connectivity'
```

The redrive command requires workspace ID, **public event ULID**, operator ID, and reason. It only redrives a dead general message. The action resets the attempt counter and writes an **immutable `approval_outbox_redrives` audit record** with the prior attempt count. It does not alter the event payload or its idempotency key. Restrict these privileged Artisan commands to trusted operators; `--operator` is an audit label supplied by that operator, not independent authentication.

Monitor the `dead` count and the age of the oldest pending item. Dead-lettered events block later events for their own request until investigated and redriven. Never automatically redrive a poison message without diagnosing the failure.

## Testing

Run PHPUnit commands from a package checkout with its development dependencies installed; run Artisan commands from the host application.

```bash
php scripts/check-autoload.php
php scripts/smoke-general-outbox.php
vendor/bin/phpunit --filter=ApprovalOutboxEventTest
vendor/bin/phpunit --filter=ApprovalGeneralOutboxDispatcherTest
vendor/bin/phpunit --filter=ApprovalBusinessExecutionTest
vendor/bin/phpunit --filter=ApprovalTimeoutExecutionTest
```

Laravel `RefreshDatabase` tests use Eloquent repositories and transactions; only the host broker publisher is a test double. Run the tests with PostgreSQL/MySQL as well as SQLite where feasible, and add independent-worker race tests to the release gate.

## Migration

`2026_12_13_000019_create_approval_outbox_redrives_table.php` creates the redrive audit table and indexes. It uses existing outbox lease/retry columns from the timeout delivery migration. Do **not** re-run or edit the historical outbox migrations. Existing outbox records remain unchanged.

## Architecture

- `src/Application/DTO/ApprovalOutboxEvent.php` — trusted event value object.
- `src/Application/Port/Out/ApprovalEventPublisher.php` — host durable broker port.
- `src/Application/Port/Out/Persistence/GeneralOutboxDeliveryRepository.php` — delivery state port.
- `src/Application/Port/Out/Persistence/Records/GeneralOutboxLease.php` — DB lease snapshot.
- `src/Application/Services/ApprovalGeneralOutboxDispatcher.php` — application relay.
- `src/Infrastructure/Adapter/Out/Persistence/Repositories/EloquentGeneralOutboxDeliveryRepository.php` — SQL locking and persistence adapter.
- `src/Infrastructure/Console/*` — privileged CLI adapters.

There are **no Laravel or Eloquent dependencies** in Domain or Application.
