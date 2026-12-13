# Host Integration Kit

[Documentation home](README.md)

The host integration kit is **opt-in**. It follows `Tetranyble\Approval` Ports and Adapters boundaries. Register `ApprovalHostIntegrationServiceProvider` **after** the package provider in the host Laravel application's providers list. It will not overwrite an existing port binding.

## Contracts supplied vs host-owned implementations

| Package adapter or helper | Host must supply |
| --- | --- |
| `HasApprovals` + `ApprovalSubject` + guarded subject application/query ports | An Eloquent business model with `workspace_id` and `approvalWorkflowKey()` |
| `AbstractApprovalRuntimeProvider` or `AbstractSubjectApprovalRuntimeProvider` | Trusted subject lookup, maker, routing facts, directory, automation facts |
| Six permission-backed guards | `ApprovalPermissionAuthorizer` with default-deny policy |
| `LaravelAuthenticatedApprovalPrincipalResolver` | `ApprovalHttpWorkspaceResolver` backed by authenticated membership/session |
| `AbstractApprovedBusinessActionHandler` | Atomic, idempotent business operation + workflow handler registration |
| `AbstractApprovalEventPublisher` | Durable broker transport with consumer deduplication |
| `AbstractTimeoutEscalationHandler` | Idempotent, authorized escalation behavior and handler registration |
| Existing `TimeoutReminderSender` | Recipient lookup + real notification adapter |

### Explicit host setup

```php
// In the host application's service provider, after registering the package:
$this->app->bind(ApprovalPermissionAuthorizer::class, HostApprovalPermissionAuthorizer::class);
$this->app->bind(ApprovalHttpWorkspaceResolver::class, HostApprovalWorkspaceResolver::class);
$this->app->bind(ApprovalRuntimeProvider::class, HostApprovalRuntimeProvider::class);
$this->app->bind(TimeoutReminderSender::class, HostTimeoutReminderSender::class);
$this->app->bind(ApprovalEventPublisher::class, HostApprovalEventPublisher::class);
$this->app->tag([HostLoanApprovalHandler::class], 'approval.business.handlers');
$this->app->tag([HostEscalationHandler::class], 'approval.timeout.escalation');
```

The class names beginning `Host` in this example are placeholders. See `examples/HostApprovalIntegrationServiceProvider.php.example` for a complete host binding pattern. **Do not enable the HTTP API until the three mandatory security/runtime ports have been provided.**

### Permission abilities

Every permission adapter denies access unless `ApprovalPermissionAuthorizer::allows()` explicitly returns true. Relevant abilities are:

- `approval.submit`, `approval.vote`, `approval.cancel`
- `approval.list`, `approval.view`, `approval.history.view`, `approval.inbox.view`
- `approval.exception.task.view`, `approval.exception.review`, `approval.veto.review`
- `approval.workflow.manage`, `approval.delegation.manage`

Always evaluate the **workspace**, actor, operation, workflow, stage and request context—not just a global ability. An administrative `operation` value is provided in the context. Exception inbox visibility **does not authorize** exception submission; the application performs its own write-side checks.

### Eloquent business-model trait

```php
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovals;

final class Loan extends \Illuminate\Database\Eloquent\Model implements ApprovalSubject
{
    use HasApprovals;

    public function approvalWorkflowKey(): string { return 'LOAN_APPROVAL'; }
}

$result = $loan->submitForApproval($commandKey);
$history = $loan->approvals();
$latest = $loan->latestApproval();
$authorized = $loan->isApprovalAuthorized();
```

The trait requires a **persisted** model with a nonempty `workspace_id`, and uses `getMorphClass()` as `subject_type`. Set up Laravel's morph map if you want a stable business alias (recommended). The current authenticated principal is resolved by default. An explicit `actorId` is allowed only when it matches the authenticated actor or comes from trusted non-HTTP console/job context, subject to host authorization. Never forward client-provided actor IDs.

All returned summaries contain **only** `uuid`, `status`, `workflow_key`, `workflow_version_id`, and `last_changed_at`. No internal keys, business subject IDs, audit payloads, or Eloquent models are returned. Both workspace-list and per-request view authorization are enforced; inability to read a subject's approvals raises an authorization exception rather than silently claiming none exist.

`hasPendingApproval()` and `isApprovalAuthorized()` reflect the **latest request** for this subject and workflow, not whether an older historical request ever reached that state. The history helper is intentionally bounded to 100 results; advanced pagination stays on the existing approval query API. See [subject fluent API](subject-fluent-api.md) for resubmission, optional business facts, public references and complete requisition/change examples.

### Business effect boundaries

The business action's `requestId` and `subjectId` are internal. The host handler must load the business record **within the supplied workspace**, verify the subject and workflow match, and atomically deduplicate the `idempotencyKey` together with the business effect. When the effect leaves the database (payment, external system), pass that stable key to the downstream provider or use its own transactional outbox. The example base handler does **not** promise exactly-once external effects by itself.

The outbox publisher MUST throw if durable delivery fails. No black-hole or success-pretending publisher is included. Timeout notification recipients, permission policy, and workspace membership remain host-owned.

### Apply and verify

Run PHPUnit commands from a package checkout with its development dependencies installed; run Artisan commands from the host application.

```bash
composer dump-autoload
vendor/bin/phpunit --filter=ApprovalHostIntegrationTest
vendor/bin/phpunit --filter=ApprovalSubjectQueryServiceTest
vendor/bin/phpunit --filter=ApprovalApplicationServiceTest
```

The additional tests do not replace existing PostgreSQL/MySQL concurrency and lifecycle tests.

### Concrete idempotent business-handler example

`examples/LoanApprovalBusinessHandler.php.example` demonstrates a host-specific loan handler with a workspace-scoped row lock and a durable unique execution key on the **loan table**. It is intentionally not autoloaded; adapt its table and status names before use. It marks a loan *ready* for disbursement, not disbursed. Real fund movement requires a separate idempotent transfer operation/provider and suitable ledger guarantees.

### Optional Laravel Gate permission adapter

`LaravelGateApprovalPermissionAuthorizer` can be explicitly bound instead of a custom `ApprovalPermissionAuthorizer`, for HTTP requests **only**. It requires the authenticated user ID to match the command's actor ID and denies unauthenticated or mismatched actors. Every Gate must be defined in the host and must independently verify workspace membership and the operation context:

```php
$this->app->bind(
    \Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer::class,
    \Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization\LaravelGateApprovalPermissionAuthorizer::class,
);

Gate::define('approval.submit', static function (User $user, string $workspaceId, array $context): bool {
    return $user->belongsToWorkspace($workspaceId)
        && $user->canSubmitWorkflow($context['workflow_key'] ?? '');
});
```

The `User` methods above are host examples, **not** package APIs. Undefined Gate abilities deny by default. Do not use this adapter for CLI workers, impersonated actors, or system commands without an authenticated principal. Bind a host authorization provider with explicit service-actor policy instead.

## Centralized workspace context

The legacy HTTP-specific workspace resolver is only required in legacy mode. For new integrations configure `single` or `multi` mode as described in [Workspace resolution and tenancy](workspace-resolution.md).
