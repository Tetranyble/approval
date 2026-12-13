# Your first approval workflow

[Documentation home](README.md)

This walkthrough creates a one-stage purchase approval. It assumes you have installed the package, migrated the database, implemented the host integrations, and have two authenticated actors in the same workspace: a requester and `manager-17`. Your runtime directory must contain that manager, and permissions must authorize both actors for their respective operations. All sample identifiers are illustrative.

## 1. Define and publish the workflow

```php
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;

$stages = [[
    'key' => 'MANAGER',
    'depends_on' => [],
    'authorization' => ['mode' => 'MANUAL'],
    'decision' => ['type' => 'ANY_ONE'],
    'assignment' => ['strategy' => 'USER', 'user_ids' => ['manager-17']],
    'coordination' => 'SEQUENTIAL',
    'rejection' => [['type' => 'ANY_REJECT']],
    'timeout' => [
        ['id' => 'remind_12h', 'type' => 'REMIND', 'after_seconds' => 43200],
        ['id' => 'expire_72h', 'type' => 'EXPIRE', 'after_seconds' => 259200],
    ],
    'delegation' => 'DISABLED',
    'sod' => [['type' => 'NO_SELF_APPROVAL']],
]];

$admin = app(ApprovalWorkflowAdministration::class);
$draft = $admin->createDraft(
    $workspaceId, $administratorId, 'PURCHASE_APPROVAL', 'v1', $stages
);
$errors = $admin->validateDraft($workspaceId, $administratorId, $draft->uuid);
if ($errors !== []) {
    throw new \RuntimeException(implode('; ', $errors));
}
$version = $admin->publishDraft(
    $workspaceId, $administratorId, $draft->uuid, $draft->revision
);
```

The administrator ID must come from authorized host context, not a user-controlled field. Publication activates this version for new submissions. Subsequent edits require a new version.

## 2. Submit a persisted purchase order

Your runtime provider must look up the purchase order in the workspace, derive the maker and routing facts, and provide stage data. It must not trust the request body for facts or directory data.

```php
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;

$approval = app(ApprovalApplication::class);
$submitted = $approval->submit(new SubmitApproval(
    workspaceId: $workspaceId,
    workflowKey: 'PURCHASE_APPROVAL',
    subjectType: 'purchase_order',
    subjectId: $purchaseOrderId,
    actorId: $requesterId,
    commandKey: 'submit-purchase-demo-001',
));
```

For this configuration, the expected result is `IN_PROGRESS`, with an active `MANAGER` stage. The command key must be unique in the workspace; reuse it only for the same command retry. Use a fresh key for a new purchase order.

## 3. Record a decision

In a separate authenticated manager operation:

```php
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Domain\Decision\Vote;

$result = $approval->castDecision(new CastApprovalDecision(
    workspaceId: $workspaceId,
    requestId: $submitted->requestId,
    stageKey: 'MANAGER',
    principalId: 'manager-17',
    actorId: $authenticatedManagerId,
    vote: Vote::APPROVE,
    commandKey: 'approve-purchase-demo-001',
));
```

`principalId` is the frozen slot; `actorId` is the authenticated person. The expected status is `AUTHORIZED` if the manager is eligible and the deadline, separation of duties and other policies permit the decision. A rejected or expired request is not reopened by retrying this command.

## 4. View the approval and act on authorization

Resolve the public ULID with `ApprovalPublicIdRepository::publicRequestUuid($workspaceId, $submitted->requestId)` in trusted code. Use that ULID for the HTTP request detail and history endpoints. Do not expose the internal application identifier.

Register an `ApprovalActionRequired` listener to notify the manager and an `ApprovedBusinessActionHandler` for `PURCHASE_APPROVAL` if the host must perform a downstream operation. Authorization is not evidence that a purchase order was executed. See [events and scheduling](approval-events-and-scheduling.md) and [business execution](delegation-administration-and-business-execution.md).

For the HTTP equivalents, see [API reference](public-approval-api.md).
