# Delegation Administration and Business Execution

[Documentation home](README.md)

Delegation administration manages effective authority grants. Business execution handles downstream operations after authorization. Both use guarded application ports and durable persistence.

## Delegation administration

- Inbound contract: `Application/Port/In/ApprovalDelegationAdministration.php`.
- Commands: `GrantApprovalDelegation`, `RevokeApprovalDelegation`.
- Outbound ports: `ApprovalDelegationAdministrationGuard` (the host must implement) and `DelegationAdministrationRepository`.
- Infrastructure adapter: `EloquentDelegationAdministrationRepository` manages the existing `approval_grants` table.
- Two new tables: `approval_delegation_locks` serializes grant creation per (workspace, workflow, scope, principal, delegate), and `approval_grant_events` records immutable grant/revoke operations and idempotency receipts.
- Every business grant already has a public `uuid`; `grant_id` stays private and continues to be used as the Category 7 authority evidence ID.
- On creation, overlapping authority windows are rejected if their stage matches or either grant applies to all stages. Conflict checks run under the scope lock.
- Revocation sets `revoked_at` without deleting evidence; historical votes retain their evidence ID.
- Host guard must separately check workspace-level listing and workflow/principal-specific reads/writes. It must throw `Illuminate\Auth\Access\AuthorizationException` on access denial. No permissive guard is registered.
- Every replay rechecks host authorization; an idempotency key reused with a different payload or actor fails.
- `workspace_id` and actor identity come from the authenticated HTTP principal, not the request body.
- For use with the existing evaluator, the host must ensure the **scope key** used when granting authority matches the trusted runtime stage scope exactly.

Set `APPROVAL_HTTP_ENABLED=true` and `APPROVAL_DELEGATION_ADMIN_ENABLED=true`. HTTP routes:

| Method | Route | Purpose |
|---|---|---|
| GET | `/api/approvals/delegations` | List workspace grants (optional workflow filter) |
| POST | `/api/approvals/delegations` | Grant authority; `Idempotency-Key` required |
| GET | `/api/approvals/delegations/{uuid}` | View grant by public ULID |
| GET | `/api/approvals/delegations/{uuid}/history` | Read immutable grant/revoke history (guarded) |
| POST | `/api/approvals/delegations/{uuid}/revoke` | Revoke authority; `Idempotency-Key` required |

All HTTP outputs use the public ULID; database PK and `grant_id` are not returned.

## Business execution

**Approval authorization is not business execution**. No business operation is run inside the approval command transaction.

1. The existing application orchestrator emits `REQUEST_AUTHORIZED` and commits its audit/outbox entry together with the request.
2. `BusinessExecutionRepository::project()` reads these durable events and creates a distinct `approval_business_executions` record with a unique source outbox ID and per-request idempotency key.
3. A short database transaction leases due records. No business side effects happen inside this transaction.
4. The worker invokes the tagged `ApprovedBusinessActionHandler` for the exact `workflowKey`. The host handler owns the external operation. The `ApprovedBusinessAction` contains trusted workspace, request, workflow/version, business subject and stable idempotency key.
5. A successful handler marks **business execution** `SUCCEEDED`; failure schedules a retry or makes the execution `DEAD`. Neither result alters the approval's `AUTHORIZED` status.
6. If the process crashes after the external system succeeds but before acknowledgement, the action can be delivered again. **Every host handler must use the provided idempotency key in its own business ledger or downstream API.** Exactly-once external effects cannot be guaranteed by the package alone.

Register handlers in a host service provider:

```php
$this->app->bind(\App\Approvals\ExecuteLoanApproval::class);
$this->app->tag([\App\Approvals\ExecuteLoanApproval::class], 'approval.business.handlers');
```

The handler must implement `Tetranyble\Approval\Application\Port\Out\ApprovedBusinessActionHandler`, return a unique `workflowKey()` (e.g. `LOAN`) and implement `execute(ApprovedBusinessAction $action): void` idempotently. It must verify the expected `subjectType`, scope the business lookup to `workspaceId`, and refuse to act on a different subject category or workspace. **Do not register a no-op handler** as a production fallback.

Commands:

```bash
php artisan approval:business:execute --limit=100
```

Enable package-managed scheduling, or register this manual Laravel schedule (not both):

```php
Schedule::command('approval:business:execute --limit=100')->everyMinute()->withoutOverlapping();
```

Read status: `GET /api/approvals/{uuid}/execution`. The existing per-request `ApprovalReadAccessGuard` remains mandatory. Returned states are `NOT_AUTHORIZED`, `AWAITING_DISPATCH`, `PENDING`, `SUCCEEDED`, or `DEAD`. Internal subject IDs, approval storage versions, and handler payloads are not returned. Alerts and an operator recovery process for `DEAD` records should be implemented by the host.

## Verify

Run PHPUnit commands from a package checkout with its development dependencies installed; run Artisan commands from the host application.

```bash
composer dump-autoload
php artisan migrate
php artisan route:list --path=api/approvals
vendor/bin/phpunit --filter=ApprovalDelegationAdministrationTest
vendor/bin/phpunit --filter=ApprovalDelegationHttpTest
vendor/bin/phpunit --filter=ApprovalBusinessExecutionTest
vendor/bin/phpunit --filter=ApprovalApplicationServiceTest
```

For transactional locking and competing workers, run on PostgreSQL or MySQL in a disposable test database. The unit/smoke checks do not prove concurrent DB behavior.
