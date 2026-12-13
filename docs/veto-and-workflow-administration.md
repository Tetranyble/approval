# Veto Reviews and Workflow Administration

[Documentation home](README.md)

Veto reviews and workflow administration operate through guarded application ports.

## Veto governance

Application input port: `Application/Port/In/ApprovalApplication::recordVetoReview()`.

Required host output port: `Application/Port/Out/ApprovalVetoAccessGuard`. There is **no permissive default binding**. The guard must verify the current actor's authority, not just that the actor appears in `reviewer_ids`. It must throw a Laravel `AuthorizationException` on denial. All HTTP actor/workspace identifiers come from `ApprovalHttpPrincipalResolver`, not a JSON body.

Endpoint (when `approval.http.enabled=true`):

```
POST /api/approvals/{approval_ulid}/veto-reviews
Idempotency-Key: my-command-key-123
Content-Type: application/json

{"stage_key":"CHECK","decision":"CLEARED"}
```

To veto: `{"stage_key":"CHECK","decision":"VETOED","reason_code":"POLICY_BREACH"}`.

Rules:

* Only configured, currently authorized, active-workspace designated veto reviewers are accepted.
* Requester/maker and voting-slot holders are ineligible. Veto clearance is **not** a positive quorum vote.
* A single veto rejects immediately; all configured reviewers must clear a stage before it can be approved.
* Each reviewer writes one immutable review. The aggregate reconstitutes all committed evidence from `approval_veto_reviews` and validates against the **pinned published workflow**.
* Parent approval row lock, aggregate update, evidence insert, audit event, outbox and command receipt share the same database transaction.
* Command retries recheck host authorization before revealing prior results.

**Binding example:**

```php
$this->app->bind(
    \Tetranyble\Approval\Application\Port\Out\ApprovalVetoAccessGuard::class,
    \App\Approval\Authorization\VetoGuard::class,
);
```

## Workflow administration

Required host port: `Application/Port/Out/WorkflowAdministrationGuard`. No allow-all default. The host must control `CREATE_DRAFT`, `UPDATE_DRAFT`, `VALIDATE_DRAFT`, `PUBLISH`, `RETIRE`, `READ_DRAFT`, `READ_VERSION`, `LIST_DRAFTS`, `LIST_VERSIONS` independently, scoped by authenticated workspace and workflow key.

Application input port: `Application/Port/In/ApprovalWorkflowAdministration`.

Enable both the existing public API and the independently gated administration routes:

```dotenv
APPROVAL_HTTP_ENABLED=true
APPROVAL_WORKFLOW_ADMIN_ENABLED=true
```

Existing `approval.http.middleware` authentication middleware applies to all admin routes. Do not enable until both the host `ApprovalHttpPrincipalResolver` and `WorkflowAdministrationGuard` are bound.

### HTTP routes

| Verb | Path | Function |
| --- | --- | --- |
| GET | `/api/approvals/workflows/drafts` | List drafts (optional `workflow_key`, `limit<=100`) |
| POST | `/api/approvals/workflows/drafts` | Create draft |
| GET | `/api/approvals/workflows/drafts/{uuid}` | Inspect draft |
| PUT | `/api/approvals/workflows/drafts/{uuid}` | Replace draft stages; requires `If-Match: "revision"` |
| POST | `/api/approvals/workflows/drafts/{uuid}/validate` | Compile/validate draft without publishing |
| POST | `/api/approvals/workflows/drafts/{uuid}/publish` | Publish immutable version; requires `If-Match: "revision"` |
| GET | `/api/approvals/workflows/versions` | List published versions |
| GET | `/api/approvals/workflows/versions/{uuid}` | Inspect a published version |
| POST | `/api/approvals/workflows/versions/{uuid}/retire` | Retire active version (body `reason_code`) |

Create body:

```json
{
  "workflow_key": "LOAN_APPROVAL",
  "version_id": "v2",
  "stages": ["...complete stage configuration objects..."]
}
```

Workspace and actor IDs are **always resolved from authentication**, never from HTTP JSON. All public records and URLs use ULIDs; numeric primary keys are only used internally.

### Publication semantics

* Workflow drafts live in `approval_workflow_drafts`. They can be replaced only with the expected revision; every change is audited.
* Publishing recompiles configuration with the host-registered governance, custom rules, handlers and assignment strategies. Invalid definitions cannot be published.
* Published JSON and hashes in `approval_workflows` are never updated by this API.
* The `approval_workflow_heads` row is locked for publishing and retirement; it selects **exactly one** version for **new submissions**. Retiring it leaves the pointer null; **no fallback** to older versions is allowed.
* Historical versions stay loadable through `findPublished(workspace,key,version)` so in-flight approvals and audit reconstruction remain intact.
* `approval_workflow_admin_events` captures who created, revised, published or retired each definition, within the publication transaction.
* A published version cannot be edited or republished. Use a new `version_id` for changes.

### Example host binding

```php
$this->app->bind(
    \Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard::class,
    \App\Approval\Authorization\WorkflowAdministrationGuard::class,
);
```

### Database upgrades and verification

The additive migration `2026_12_13_000016_create_approval_workflow_administration_tables.php` creates three tables and backfills active workflow pointers without rewriting historic published JSON. Apply after the pre-existing ULID/workspace migration.

Run PHPUnit commands from a package checkout with its development dependencies installed; run Artisan commands from the host application.

```bash
composer dump-autoload
php artisan migrate
vendor/bin/phpunit --filter=ApprovalVetoReviewTest
vendor/bin/phpunit --filter=ApprovalWorkflowAdministrationTest
vendor/bin/phpunit --filter=ApprovalWorkflowHttpTest
vendor/bin/phpunit --filter=ApprovalApplicationServiceTest
vendor/bin/phpunit --filter=ApprovalExceptionReviewTest
vendor/bin/phpunit --filter=ApprovalTimeoutExecutionTest
```

For production, also run concurrent publish/retire and simultaneous veto/vote scenarios on PostgreSQL or MySQL. SQLite tests alone do not establish row-lock behavior.

**Integration caution:** Prior tests that directly insert `approval_workflows` without going through the management service must also insert/update `approval_workflow_heads`. The included test fixtures were adjusted. Where host code inserts publications directly, migrate it to the administration port.
