# Automated Exception Review — ADR-014

[Documentation home](README.md)

Automated rules may refer a stage for explicitly authorized, durable human exception review.

## Security semantics

| Automated result | Without exception review | With `ALLOW` exception review | With `DENY` exception review |
|---|---|---|---|
| `PASS` | Follow normal mode (RULE_BASED or HYBRID) | Review override not accepted; a previously pending review with different facts must be reauthorized | Not applicable |
| `FAIL` | Reject | **Never overridden** | Not applicable |
| `REVIEW` | Remain active; create one pending review task | Satisfies *only* the automated portion of authorization | Reject stage and request |

`HYBRID` still requires the normal Category 1 human quorum after an exception reviewer has allowed the automated condition. Category 5 veto, Category 9 SoD, and stage expiry remain independent. An exception reviewer does not cast a committee vote or add approval weight.

Exception reviewers must be authorized by a **host-provided** `ApprovalExceptionReviewGuard` for the configured `on_review.handler_key`, workflow, stage, rule key/version and authenticated actor. No permissive guard is provided. Additional built-in restrictions require an active workspace identity, prohibit requester/maker self-review, and disallow sharing any stage voting slot with the exception reviewer (including uncast slots in HYBRID).

## Configuration

The compiler already supports versioned `on_review` handlers. For example:

```php
[
    'key' => 'RISK_CHECK',
    'depends_on' => [],
    'authorization' => [
        'mode' => 'RULE_BASED',
        'rule_key' => 'RISK_RULE',
        'rule_version' => 1,
    ],
    'decision' => null,
    'assignment' => null,
    'coordination' => null,
    'rejection' => [],
    'timeout' => [],
    'delegation' => 'DISABLED',
    'sod' => [],
    'on_review' => ['handler_key' => 'HUMAN_REVIEW'],
]
```

`HYBRID` instead requires the existing human decision, assignment, coordination, rejection and SoD configuration. The `on_review` handler is **not** a new approval strategy; it names the host's authorization and task-delivery integration.

The host must register `RISK_RULE@1` with the `WorkflowCompiler` and supply the same immutable `AutomatedRule` instance/version through `AuthorizationEvaluator`, as with the pre-existing extension mechanism. Keep `ApprovalStageEvaluator` as a shared/singleton binding so both the orchestrator and `ApprovalExceptionReviewRegistrar` use consistent rules. Implement `ApprovalRuntimeProvider` using authoritative business data, not HTTP-supplied facts.

## Application API

```php
use Tetranyble\Approval\Application\Commands\RecordApprovalExceptionReview;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;

$result = app(ApprovalApplication::class)->recordExceptionReview(
    new RecordApprovalExceptionReview(
        workspaceId: $workspaceId,
        requestId: $requestId,
        stageKey: 'RISK_CHECK',
        actorId: $authenticatedActorId,
        decision: ExceptionReviewDecision::ALLOW, // or DENY
        reasonCode: 'REVIEW_JUSTIFIED',
        commandKey: $idempotencyKey,
    )
);
```

The command loads the parent `ApprovalRequest` using the existing transactional lock, verifies the pending task, authenticates the reviewer, re-evaluates the pinned automated rule, checks the frozen facts hash, records an immutable review child entity, updates the exception task, re-evaluates the stage, and persists audit/outbox events and a command receipt **in the same transaction**. The receipt fingerprint prevents reuse of the same key with different inputs.

To list pending tasks **within an authorized host-side inbox service**, use:

```php
$tasks = $exceptionReviews->pendingForHandler($workspaceId, 'HUMAN_REVIEW', limit: 50);
```

The repository lists only tasks for active stages of in-progress workspace-scoped requests; it does **not** authorize who may see them. Filter/authorize before returning them to an HTTP client. This is an advisory list; always revalidate through the command under lock.

## Persistence and delivery

Migration `2026_12_13_000013_create_approval_exception_reviews_table.php` adds a unique task row per request/stage, frozen handler/rule/version/reason/facts hash, and immutable decision provenance. `ApprovalSnapshotMapper` reconstitutes completed reviews as `ApprovalExceptionReview` child entities; pending tasks remain in the database ledger. `ApprovalRequestReconstitutor` validates reviews against the pinned compiled stage.

`ApprovalExceptionReviewRegistrar` is called after inserting/updating the aggregate, inside the current transaction. For a new `REVIEW`, it creates one task and a uniquely keyed `APPROVAL_EXCEPTION_REVIEW_REQUIRED` outbox message. This is an **outbox event**, not an immediate notification; a host-owned consumer can create a review inbox item or notify authorized reviewers after commit. A consumer must check the task is still pending and the stage still active before delivering a delayed notification. `EXPIRE` or cancellation marks pending tasks `CANCELLED` (including through the background expiry processor when the registrar is wired).

## Important rules

- **Only `REVIEW` is overrideable.** A reviewer cannot turn `FAIL` into `PASS`.
- **Protected facts are pinned.** If a requested review's rule/version, handler, reason or trusted facts change, the stage fails closed for further actions. Cancel and resubmit through a new, authorized workflow rather than silently replacing the original task.
- **Only one terminal exception decision per stage.** `ALLOW` and `DENY` are immutable. A new command key cannot reverse a recorded decision.
- **HYBRID means AND.** Exception allowance is not a substitute for ordinary human approvals.
- **No implicit delegation.** Exception-review authority is independent from the approval-slot delegation policy.
- **No business execution.** The review command does not disburse funds or invoke external business operations.

## Host bindings

Do not install an allow-all `ApprovalExceptionReviewGuard`. Example shape:

```php
final class BankExceptionReviewGuard implements
    \Tetranyble\Approval\Application\Port\Out\ApprovalExceptionReviewGuard
{
    public function assertCanReview(
        \Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity $identity,
        string $stageKey,
        string $handlerKey,
        string $ruleKey,
        int $ruleVersion,
        string $actorId,
    ): void {
        // Resolve the authenticated actor from a trusted context.
        // Enforce workspace, handler-specific permission and effective scope.
        // Throw an AuthorizationException if the actor is not authorized.
        throw new \Illuminate\Auth\Access\AuthorizationException(
            'Provide a real bank-specific reviewer authorization implementation'
        );
    }
}
```

Register the real implementation using Laravel's service container. The package intentionally does not provide one. The Eloquent repository and registrar are registered by the package service providers.

## Verification

Run these tests from the package checkout after `composer install`. Run migrations separately in your host application as described in [installation](installation.md).

```bash
composer dump-autoload
php artisan migrate
vendor/bin/phpunit --filter=ApprovalExceptionReviewTest
vendor/bin/phpunit --filter=ApprovalFactoryTest
vendor/bin/phpunit --filter=ApprovalApplicationServiceTest
vendor/bin/phpunit --filter=ApprovalTimeoutExecutionTest
```

The package feature tests use `RefreshDatabase`. Real MySQL/PostgreSQL concurrency, row-lock behavior, job delivery, and host authorization policy should be tested against a disposable integration database before production. An isolated PHP smoke harness was also run without Laravel; it does not establish database correctness.

### Scope boundaries

Exception review is available through the application port and the [HTTP API](public-approval-api.md). The general event dispatcher and exception inbox are included. Host permissions, notification routing, and an explicit reauthorization process for changed business facts remain host responsibilities.
