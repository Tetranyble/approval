# Laravel events, actionable approval notices, and package schedules

[Documentation home](README.md)

## Delivery boundary

The approval aggregate emits its domain events within an application command. `ApprovalEventPersister` stores audit and outbox records **in the same database transaction**. The general outbox worker publishes later, after that transaction commits. Never call Mail, SMS, or external APIs inside the approval transaction.

The package exposes these host-facing Laravel events:

| Event | Trigger | Intended host use |
| --- | --- | --- |
| `ApprovalLifecyclePublished` | All general approval lifecycle events | Requester/status/history notifications, analytics, audit integration |
| `ApprovalActionRequired` | Active human stage, or next sequential turn after a vote | Email/SMS/push for one eligible principal |
| `ApprovalExceptionReviewRequired` | Persisted pending exception task | Route to an authorized review team via `handlerKey` |
| `ApprovalVetoReviewRequired` | Stage activated with required veto reviewers | Notify designated reviewers (not ordinary quorum voters) |
| `ApprovalReminderDue` | Timeout reminder worker | Reminder notification, provider idempotency |
| `ApprovalEscalationDue` | Explicitly tagged escalation handler | Notify the escalation team or enqueue authorized follow-up |

No contact details are inferred from actor IDs. The host must resolve actual contacts and membership. The action event reflects a **best-effort after-commit snapshot**; check current inbox/authorization before presenting a one-click approval link. Never approve from a notification without authenticating and authorizing the actor through the API.

A lifecycle listener is mandatory when `APPROVAL_LARAVEL_EVENTS_ENABLED=true`; otherwise publication throws and the outbox retries/dead-letters instead of silently losing events. See `approval:outbox:status` and `approval:outbox:redrive`.

### Example listener registration

```php
use Illuminate\Support\Facades\Event;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\{
    ApprovalLifecyclePublished, ApprovalActionRequired,
    ApprovalExceptionReviewRequired, ApprovalVetoReviewRequired, ApprovalReminderDue, ApprovalEscalationDue
};

// In an application service provider:
Event::listen(ApprovalLifecyclePublished::class, App\Listeners\RecordApprovalLifecycle::class);
Event::listen(ApprovalActionRequired::class, App\Listeners\QueueApprovalActorNotification::class);
Event::listen(ApprovalExceptionReviewRequired::class, App\Listeners\QueueApprovalExceptionNotification::class);
Event::listen(ApprovalVetoReviewRequired::class, App\Listeners\QueueApprovalVetoNotification::class);
Event::listen(ApprovalReminderDue::class, App\Listeners\QueueApprovalReminder::class);
Event::listen(ApprovalEscalationDue::class, App\Listeners\QueueApprovalEscalation::class);
```

Each host listener must durably accept its work (e.g., via a persistent queue or a notification-outbox row), be idempotent on `idempotencyKey`, and must not expose private actor IDs or internal database keys in public URLs. The Laravel event bridge is an **opt-in application-local transport**, not a broker substitute. With a non-durable `sync` queue or side-effect-only listeners, delivery durability is limited by the host integration. For cross-service delivery, bind your own `ApprovalEventPublisher` to RabbitMQ, Kafka, SQS, etc. instead.

For sequential stages, the published workflow determines order. Only the first undecided principal gets an `ApprovalActionRequired` event; `DECISION_RECORDED` advances notifications to the next principal if the stage is still active. Parallel stages announce all unvoted slots at activation. Notification deliveries are at least once; keys are stable across retries.

Exception-review notifications contain the registered handler key, **not a reviewer identity**. The host resolves authorized reviewers and validates access via the existing exception-review guard. This does not authorize a decision.

### Opt in

```dotenv
APPROVAL_LARAVEL_EVENTS_ENABLED=true
APPROVAL_LARAVEL_REMINDERS_ENABLED=true
APPROVAL_SCHEDULE_ENABLED=true
APPROVAL_SCHEDULE_TIMEOUTS_PROCESS=true
APPROVAL_SCHEDULE_TIMEOUTS_DELIVER=true
APPROVAL_SCHEDULE_BUSINESS_EXECUTE=true
APPROVAL_SCHEDULE_OUTBOX_DISPATCH=true
APPROVAL_SCHEDULE_BATCH_LIMIT=100
APPROVAL_SCHEDULE_OVERLAP_MINUTES=10
```

All keys are declared in `config/approval.php` and `.env.example`.

**Do not enable package scheduling while manually scheduling these same commands.** Schedule registration is off by default to preserve existing installations. The host still runs Laravel `schedule:run` every minute (or `schedule:work`). `withoutOverlapping` relies on a shared persistent cache in multi-server deployments. Database leases protect the underlying workers as well.

### Useful commands

```bash
php artisan approval:diagnose
php artisan approval:diagnose --json
php artisan approval:outbox:status
php artisan approval:outbox:status --workspace=workspace-001
php artisan approval:outbox:dispatch --limit=100
php artisan approval:timeouts:process --limit=100
php artisan approval:timeouts:deliver --limit=100
php artisan approval:business:execute --limit=100
php artisan schedule:list
```

The package doesn't create `ShouldQueue` jobs for every approval operation: the outbox and timeout workers already supply durable leasing/retries. Host notification listeners may be queued on the host's chosen durable queue.

### Designing a reliable email/SMS listener

Use a synchronous Laravel listener to durably record a notification intent, then let a host queue worker deliver it. The listener should accept the event only after the insert commits. For example, this is an **illustrative host implementation**; `NotificationIntent` and its migration belong to your application, not the package:

```php
use App\Models\NotificationIntent;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalActionRequired;

final class QueueApprovalActorNotification
{
    public function handle(ApprovalActionRequired $event): void
    {
        NotificationIntent::query()->firstOrCreate(
            ['idempotency_key' => $event->idempotencyKey],
            [
                'workspace_id' => $event->workspaceId,
                'approval_uuid' => $event->approvalUuid,
                'stage_key' => $event->stageKey,
                'recipient_id' => $event->principalId,
            ],
        );
    }
}
```

The host table needs a database unique constraint on `idempotency_key`, guarded writes, and its own durable delivery/lease/retry fields. Handle duplicate-key races idempotently; never swallow unrelated database failures. A separate sender resolves the current recipient, verifies workspace membership and permission, and sends email/SMS with the same key where supported. Use an authenticated deep link containing `approvalUuid` rather than a URL that authorizes a vote by itself. A principal is a frozen slot, not necessarily the current delegate. Resolve any delegated notification recipients explicitly. Register a lifecycle listener as well; this example does not replace that mandatory listener.

## Operational limitations

- A consumer crash after sending a notification but before acknowledging the outbox event can resend it. Deduplicate on the event's idempotency key.
- A stage may close between its post-commit actionable-state check and notification delivery; the notification is not an authorization token.
- Veto reviewers and other exceptional actors are not inferred from frozen voting slots; the host must route to the appropriate authorized people.
- Package schedules do not install OS cron or workers; deploy those separately.
- Enabling the Laravel bridge without a lifecycle listener intentionally blocks general outbox progress. Check `approval:diagnose` and register listeners before enabling it.

### Optional escalation adapter

To use Laravel events for one configured escalation handler, explicitly register and tag an adapter in a host provider:

```php
use Tetranyble\Approval\Infrastructure\Adapter\Out\Notification\LaravelApprovalTimeoutEscalationHandler;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;

$this->app->singleton('approval.escalation.compliance', static function ($app) {
    return new LaravelApprovalTimeoutEscalationHandler(
        'COMPLIANCE_ESCALATION',
        $app['events'],
        $app->make(ApprovalPublicIdRepository::class),
    );
});
$this->app->tag(['approval.escalation.compliance'], 'approval.timeout.escalation');
```

No default escalation key or assignment change is installed. The host listener must verify current authority before making business changes.
