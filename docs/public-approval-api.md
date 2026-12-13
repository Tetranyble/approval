# Approval HTTP API and Read-Side Query Layer

[Documentation home](README.md)

## Integration contract

The optional HTTP adapter exposes the approval application ports. All existing application commands remain authoritative. HTTP controllers never evaluate a domain rule, calculate a quorum, or modify an Eloquent approval directly.

The HTTP interface is **disabled by default**. Before enabling it, the host application **MUST** bind:

- `Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver` — derives both workspace ID and actor ID from a validated authenticated user/session; NEVER from request JSON, query parameters, or a client-supplied workspace header.
- `Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard` — supplies workspace- and scope-aware list, view, history, inbox, and exception-task read permissions.
- The existing `ApprovalAccessGuard`, `ApprovalRuntimeProvider`, and for exception decisions `ApprovalExceptionReviewGuard`.

Keep the host's read-task permission consistent with the write-side exception-review guard. Seeing a task is **not** an authorization to approve it.

In `config/approval.php`:

```php
'http' => [
    'enabled' => true,
    'prefix' => 'api/approvals',
    'middleware' => ['auth:api'], // or host-controlled 'auth:sanctum', etc.
],
```

Bind host policies in its own service provider. The package ships **no allow-all or auto-workspace resolver**, and it rejects a request with no Laravel-authenticated user. The route group cannot be registered with an empty middleware list. Binding failures should be fixed during host setup rather than masked with permissive defaults.

## Routes

Successful resource responses use Laravel’s default `data` wrapper. Error responses may use a different envelope. Read endpoints use indexed `before` cursors and `limit` (1–100, default 20); the cursor is the preceding page's `next_cursor`, and `null` means no subsequent page.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/approvals` | List requests the host read guard permits, optional `status` |
| POST | `/api/approvals` | Submit workflow request |
| GET | `/api/approvals/inbox` | Active, unvoted **direct-principal** frozen assignment slots |
| GET | `/api/approvals/exception-inbox` | Host-authorized pending exception-review tasks |
| GET | `/api/approvals/{uuid}` | Request status, stages, votes, exception outcomes |
| GET | `/api/approvals/{uuid}/history` | Request audit timeline |
| POST | `/api/approvals/{uuid}/decisions` | Record a human approval/rejection/abstention |
| POST | `/api/approvals/{uuid}/exception-reviews` | Resolve registered automated exception task |
| GET | `/api/approvals/{uuid}/execution` | Separate business execution status |
| POST | `/api/approvals/{uuid}/veto-reviews` | Record designated veto review |
| POST | `/api/approvals/{uuid}/cancel` | Cancel request through existing application guard |

Approval commands and delegation mutations **require** `Idempotency-Key: <unique-command-key>`; client-supplied `workspace_id`, `actor_id`, `maker_id`, `requester_id`, `routing_facts`, `facts_hash`, `storage_version`, or `status` are rejected. Business facts come from the trusted `ApprovalRuntimeProvider`, not the API payload.

### Example: submission

```http
POST /api/approvals
Authorization: Bearer <host-issued-token>
Idempotency-Key: submit-loan-8f39abce
Content-Type: application/json

{"workflow_key":"LOAN_APPROVAL","subject_type":"loan","subject_id":"loan-123"}
```

Expected `201` (new) or `200` (idempotent replay), with `data.uuid`, `data.status`, and `data.replayed`.

### Example: vote

```http
POST /api/approvals/{uuid}/decisions
Authorization: Bearer <host-issued-token>
Idempotency-Key: vote-22c486bd
Content-Type: application/json

{"stage_key":"MANAGER","principal_id":"manager-17","vote":"APPROVE"}
```

`principal_id` identifies an existing frozen slot; it is not trusted as the actual actor. Actor identity always comes from the host authentication context. Delegation and SoD checks remain in `ApprovalApplicationService`.

### Exception review

```json
{"stage_key":"RISK_CHECK","decision":"ALLOW","reason_code":"REVIEW_JUSTIFIED"}
```

A registered handler and host `ApprovalExceptionReviewGuard` are mandatory. Veto reviews are available through the dedicated endpoint; see below.

## Read-side architecture

- `Application/Port/In/ApprovalQueries`: authorized read application boundary.
- `Application/Services/ApprovalQueryService`: authorization-before-query for workspace-wide endpoints; per-request authorization before sensitive detail/history; row-by-row authorized exception-task filtering.
- `Application/Port/Out/Persistence/ApprovalQueryRepository`: read adapter contract.
- `Infrastructure/Adapter/Out/Persistence/Repositories/EloquentApprovalQueryRepository`: isolated, bounded keyset SQL projections.
- `approval_assignment_slots`: indexed projection of existing immutable frozen assignment JSON. Existing rows are prevalidated and backfilled by migration `000014`. All future repository writes and Eloquent factory/model creates populate it.

The direct-assignment inbox **does not** calculate sequential actionability, dynamically evaluate substitute delegation, or assign work to a new actor. Before recording any vote, the existing application command independently checks coordination, SoD, delegation, workflow and stage status. The review inbox uses a bounded scan; an empty page may contain `next_cursor` when all scanned tasks were unauthorized.

Repository queries are designed to enforce workspace scope; a request from a different workspace resolves as `404`. Host authorization may return `403`. State conflicts are reported as `409`, input validation as `422`, and missing authentication as `401`.

## Installation / validation

Run PHPUnit commands from a package checkout with its development dependencies installed; run Artisan commands from the host application.

```bash
composer dump-autoload
php artisan migrate
php artisan route:list --path=api/approvals
vendor/bin/phpunit --filter=ApprovalQueryApiTest
vendor/bin/phpunit --filter=ApprovalHttpApiTest
vendor/bin/phpunit --filter=ApprovalApplicationServiceTest
vendor/bin/phpunit --filter=ApprovalExceptionReviewTest
vendor/bin/phpunit --filter=ApprovalTimeoutExecutionTest
```

Configure an explicitly disposable PostgreSQL/MySQL test database for production-realistic migration and locking tests. The package includes `RefreshDatabase` integration tests but their execution in a real Laravel runtime is necessary before release.

## Veto and cancellation examples

Veto review body: `{"stage_key":"MANAGER","decision":"CLEARED"}`. Use `VETOED` with an explicit `reason_code` to veto. The reviewer must be designated and independently authorized.

Cancellation body: `{"reason_code":"REQUEST_WITHDRAWN"}`.

Workflow administration and delegation management are separately gated. See [workflow administration](veto-and-workflow-administration.md) and [delegation management](delegation-administration-and-business-execution.md) for their routes, fields and concurrency contracts. Workflow draft mutations use their documented revision mechanism rather than the ordinary approval command idempotency header.

The default HTTP prefix is configurable. Never place a private internal request identifier in a public route. For read results and errors, use the resource shape returned by the installed version rather than serializing Eloquent models directly.
