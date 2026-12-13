# Subject fluent API

[Documentation home](README.md) · [Host integration kit](host-integration-kit.md) · [Managed assignments](managed-assignments.md)

A host business model owns business data; the approval engine owns attempts, frozen signatories, decisions, audit, idempotency and outbox records. It does not need an `approval_id` column on the host business table. Register `ApprovalHostIntegrationServiceProvider` and bind a trusted permission authorizer and runtime provider. Configure single/multi workspace resolution once as described in [Workspace resolution and tenancy](workspace-resolution.md); existing legacy integrations remain supported.

## Payment requisition

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\In\ProvidesApprovalActors;
use Tetranyble\Approval\Application\Port\In\ProvidesApprovalSignatureData;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovals;

class Requisition extends Model implements ApprovalSubject, ProvidesApprovalActors, ProvidesApprovalSignatureData
{
    use HasApprovals;

    public function approvalSubjectType(): string
    {
        return 'REQUISITION';
    }

    public function approvalWorkflowKey(): string
    {
        return 'PAYMENT_REQUISITION';
    }

    public function approvalSelectedActors(): array
    {
        return ['UNIT_HEAD' => $this->unit_head_id];
    }

    public function approvalSignatureData(): array
    {
        return [
            'amount' => (string) $this->total,
            'currency' => $this->currency,
            'unit_head_id' => $this->unit_head_id,
        ];
    }
}
```

Use a stable type alias and the existing model key. No particular host primary-key format is required. The optional selected-actor contract supplies only `REQUEST` positions; Internal Control & Audit and MD/CEO come from the managed assignment API. The existing `ApprovalSubject` interface is unchanged.

## Calling the API

```php
// The model must be persisted and the host authorization policy must allow submission.
$result = $requisition->submitForApproval($commandKey);
$approvalReference = $result->requestId;

// Authenticated user model implementing ApprovalActor and HasApprovalActions:
$user->approve($approvalReference, 'SIGN_OFF', $voteCommandKey);
// Or request a revision:
$user->returnApproval($approvalReference, 'SIGN_OFF', 'Correct voucher', $returnCommandKey);

// Original requester saves the revised business data, then:
$next = $requisition->resubmitForApproval($resubmitCommandKey);
```

Every new operation gets a new stable command key. A retry of the same operation uses the original key. Model-level `ApprovalOperationResult::requestId` is the public approval ULID, as with `HasApprovalActions`; low-level application ports still return internal request identifiers. `status`, `replayed`, `decisionRecorded` and `reasonCode` are preserved.

| Subject method | Return |
| --- | --- |
| `submitForApproval(string $commandKey, string\|int\|null $actorId = null)` | `ApprovalOperationResult` |
| `resubmitForApproval(string $commandKey, string\|int\|null $actorId = null)` | `ApprovalOperationResult` |
| `approvalStatus($actorId = null)` | `?ApprovalRequestStatus` |
| `approvals($actorId = null, int $limit = 20)` | Guarded public-safe history, newest first |
| `latestApproval($actorId = null)` | Latest public-safe summary or `null` |
| `hasPendingApproval($actorId = null)` | Latest status is `IN_PROGRESS` |
| `isApprovalAuthorized($actorId = null)` | Latest status is `AUTHORIZED` |
| `isApprovalRejected($actorId = null)` | Latest status is `REJECTED` |
| `isApprovalReturned($actorId = null)` | Latest status is `RETURNED` |
| `isApprovalDeferred($actorId = null)` | Latest status is `DEFERRED` |
| `isApprovalExpired($actorId = null)` | Latest status is `EXPIRED` |
| `isApprovalCancelled($actorId = null)` | Latest status is `CANCELLED` |

Status methods return false when there is no matching attempt. Authorization failures throw; they are not reported as missing records. History/status retain their original workspace + subject type + subject ID + workflow key scope. Histories are limited to 100 items. `submitForApproval` delegates to normal submission; the host must enforce any business-specific prohibition on starting a fresh attempt with a different command key.

### Authentication and background execution

Omit `actorId` for ordinary authenticated requests; the package uses its existing `ApprovalHttpContext` principal resolver and checks workspace equality. An explicit actor must match the authenticated actor. Trusted console/queue code with no authenticated request or route may supply an integer or string actor ID:

```php
$result = $requisition->submitForApproval($commandKey, actorId: $verifiedJobActorId);
$history = $requisition->approvals(actorId: $verifiedJobActorId);
```

The job must obtain that identity from trusted server-side state, not the queued equivalent of unverified HTTP input. Host guards still enforce the actor's rights, including workspace membership. A Gate-only HTTP authorizer will deny unauthenticated jobs unless replaced by a suitable host authorization implementation. Never use the subject methods as an unauthenticated system bypass.

## Trusted runtime provider

The optional contracts work through `AbstractSubjectApprovalRuntimeProvider`, an opt-in alternative to `AbstractApprovalRuntimeProvider`. Existing runtime providers remain valid, but must explicitly map the optional facts themselves if not using the new template. Register the host implementation:

```php
$this->app->bind(ApprovalRuntimeProvider::class, HostSubjectRuntimeProvider::class);
```

A host implementation must provide the following three protected methods (imports omitted for brevity):

```php
protected function loadSubject(string $workspaceId, string $subjectType, string $subjectId): ?ApprovalSubject
{
    // Fixed type registry, never a class name supplied by a client.
    // Example assumes both host tables have workspace_id. For a fixed-workspace
    // model, explicitly verify $workspaceId and adapt the persistence query.
    return match ($subjectType) {
        'REQUISITION' => Requisition::query()->where('workspace_id', $workspaceId)->find($subjectId),
        'CHANGE_REQUEST' => ChangeRequest::query()->where('workspace_id', $workspaceId)->find($subjectId),
        default => null,
    };
}

protected function buildSubmission(ApprovalSubject $subject, SubmitApproval $command, DateTimeImmutable $at): SubmissionData
{
    // Host-specific authoritative lookup, including maker and routing facts.
    return $this->businessFacts->submission($subject, $command, $at);
}

protected function buildStage(ApprovalSubject $subject, ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
{
    // Host-specific scope, active membership directory, automation/rejection facts and owner.
    return $this->businessFacts->stage($subject, $identity, $stageKey, $at);
}
```

`businessFacts` is illustrative host-owned logic, not a package service. See `tests/Integration/ApprovalSubjectFluentApiTest.php` for a concrete database-backed provider and real application calls. The template independently verifies the returned subject's workspace, stable type, ID and workflow key, and the stage directory's workspace. It normalizes selected actor IDs without imposing numeric or UUID formatting, populates `StageData::selectedActors`, and computes `SubmissionData::signatureFingerprint` and `StageData::signatureFingerprint` from the reloaded subject. It never reads the model instance passed to the trait for signature or eligibility facts. Use consistent database reads/locking for the host subject and its related data; cross-database consistency is a host responsibility.

`ApprovalSignatureFingerprint::hash()` recursively sorts associative string keys, preserves list order and scalar types, and generates lowercase SHA-256 from JSON-safe data. Represent money as normalized decimal strings, dates as stable strings, and ID fields in their stable host representation. Include **every** business fact whose alteration must invalidate retained signatures. The package separately checks maker, scope and frozen assignment positions. Existing custom fingerprints are not automatically migrated: changing hashing algorithms may invalidate prior signatures; use the existing runtime algorithm until a deliberate migration or accept conservative invalidation.

## IT change request

A change model only needs `ApprovalSubject` and `HasApprovals` if all positions are managed and revision policy is `RESET`:

```php
public function approvalSubjectType(): string
{
    return 'CHANGE_REQUEST';
}

public function approvalWorkflowKey(): string
{
    return match ($this->type) {
        'STANDARD', 'NORMAL', 'MAJOR' => 'IT_CHANGE_REQUEST',
        'EMERGENCY' => 'IT_CHANGE_REQUEST_EMERGENCY',
        default => throw new \DomainException('Unsupported change request type'),
    };
}
```

Seed the example configured workflow catalog and manage the six signatory positions separately from the business record. The change workflow supports returns/deferrals and resets previous signatures on resubmission; requester auto-sign remains subject to configured assignment and normal authorization. Emergency timing and escalation remain the published workflow's policy, not trait logic.

### Workflow identity and retries

Resubmission resolves the latest subject attempt **across workflow keys** to avoid silently missing a returned normal change after emergency reclassification. A changed workflow key is rejected: the existing engine pins the predecessor workflow/version, and does not implicitly migrate an attempt to a new workflow. A deliberate reclassification must be handled through an explicit host business policy, not the resubmission helper. The runtime template also checks the persisted workflow key, so a stale model cannot bypass this check. Existing history/status queries remain workflow-scoped.

The subject service checks the command receipt first on retries, resolves the original predecessor, validates the subject/workspace/workflow and delegates to `ApprovalRevisionApplication`. The engine still validates original requester, status, revision policy and command fingerprint under lock and enforces unique predecessor links. Resubmission additionally requires existing list/view access to resolve the attempt. Concurrent database conflicts retain existing engine retry semantics; retry using the same command key. If a later attempt is already present, an unrelated command key is not treated as a replay.

This release widens the infrastructure `ApprovalSubjectLookup::requestIds()` workflow argument to `?string`; custom implementations must accept `null` to search across workflow keys while retaining workspace/type/ID scoping. No database schema changes are required.

## Business status

`AUTHORIZED` does not mean a requisition has been disbursed or a change implemented. Continue using the existing durable business execution/outbox mechanisms for those actions. Do not implement payment or change execution in a model callback triggered by a read helper.

## Verification

```bash
composer install
vendor/bin/phpunit --filter=ApprovalSubjectFluentApiTest
vendor/bin/phpunit --filter=ApprovalSignatureFingerprintTest
composer quality
```

The fluent integration fixture uses real SQLite persistence, actual application services, workflow seeding, managed assignments and the authenticated actor trait. Host directory/permission policies are deterministic test adapters. Existing cross-database engine/concurrency tests are separate; the fixture does not claim to verify MySQL/PostgreSQL concurrency.
