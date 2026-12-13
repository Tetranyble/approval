# Managed signatory assignments

`CONFIGURED` is an additional assignment strategy. A published workflow declares required signatory positions, not their current holders. `MANAGED` positions are assigned through the workflow administration API. `REQUEST` positions are supplied by the host's trusted runtime data for the submitted subject. Existing assignment strategies remain unchanged.

## Configure and seed

For a fresh workspace, copy `examples/revisable-workflows.php` and `examples/configured-workflows.php` into a suitable host configuration location, or inline their returned arrays in `approval.catalog.workspaces`. These examples contain the Airvend requisition, ordinary change and emergency change workflows. Substitute the actual workspace reference. If replacing previously published GROUP definitions, increment their `version_id` before seeding.

A stage's assignment definition looks like:

```php
'assignment' => [
    'strategy' => 'CONFIGURED',
    'positions' => [
        ['key' => 'UNIT_HEAD', 'name' => 'Unit Head', 'source' => 'REQUEST', 'required' => true],
        ['key' => 'MD_CEO', 'name' => 'MD/CEO', 'source' => 'MANAGED', 'required' => true],
    ],
],
```

All positions are required in this implementation. Use parallel coordination; weighted voting still requires explicit USER assignments. For unanimous signing, use `decision.type = ALL`. The engine counts distinct actors, not positions. An incomplete configuration blocks submission. `approval:seed` and `approval:seed --sync` publish and retire workflow versions, not user assignments; they never overwrite the assignment map.

## Management API

Enable the existing approval HTTP API and workflow administration. The workflow-version reference is a package-owned public ULID, obtained from the workflow versions endpoint. The stage key comes from its definition.

| Method | Path (relative to configured approval API prefix) |
| --- | --- |
| GET | `/workflows/versions/{workflowReference}/stages/{stageKey}/assignments` |
| PUT | `/workflows/versions/{workflowReference}/stages/{stageKey}/assignments` |
| GET | `/workflows/versions/{workflowReference}/stages/{stageKey}/assignments/history` |

GET returns the configured positions, the managed actors and a revision (0 before the first assignment). PUT atomically replaces the complete managed map; omit a position to detach its actor. Use the current revision from GET in the `If-Match` header, for example `If-Match: "0"`.

```json
{
  "assignments": [
    {"position_key": "INTERNAL_CONTROL_AUDIT", "actor_id": 42},
    {"position_key": "MD_CEO", "actor_id": "EMP/CEO"}
  ]
}
```

Only MANAGED positions may appear in this payload. An empty array detaches all managed actors. Stale revisions return 409. Management operations use `WorkflowAdministrationGuard`, with `READ_ASSIGNMENTS` and `MANAGE_ASSIGNMENTS` operations. The application must bind `ApprovalActorDirectory` to an implementation that verifies the selected actor exists, is active and belongs to the correct workspace. No allow-all binding is supplied. The actor performing administration is resolved from authenticated context, not this payload. The audit journal records the old and new maps.

The map is keyed by workspace, workflow key and stage key. Keep position keys stable across workflow versions only if their business meaning is unchanged. Each workflow (including emergency and ordinary change workflows) has its own managed map. Administrators must configure both. New stages freeze the currently applicable map and its distinct voting slots; already activated stages do not change when assignments are edited. Historic snapshots retain the mapping. Actor revocation/active status and authorization are still evaluated when a vote is cast.

## Host identity and runtime

Host references are stable opaque strings, or integers represented canonically as strings at the application boundary. For example `42` and `"42"` refer to the same identity; `"0042"` remains distinct. The host must consistently choose its representation, including case and workspace. Actor references are limited to 100 bytes by the existing storage contract; no ULID/UUID check is applied. Use case-sensitive identifier storage. Package-owned public references are still ULIDs; internal primary keys never become actor identities.

The existing `ApprovalRuntimeProvider` must supply a trusted `StageData` directory of eligible active host people and `selectedActors` for REQUEST positions. Load these from authoritative host records, not raw HTTP parameters. Include frozen actor identities when loading runtime facts for existing requests, even if role holders change. For a requisition this is `selectedActors: ['UNIT_HEAD' => $persistedUnitHeadReference]` when constructing `StageData`. Preserve the existing protected signature fingerprint integration. Revisions retain signatures only when the frozen position mapping and other existing retention requirements remain unchanged.

The `ApprovalSubject` contract and `HasApprovals` trait are unchanged.

## Actor convenience methods

```php
use Tetranyble\Approval\Application\Port\In\ApprovalActor;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovalActions;

// Inside the existing authenticated User model:
use HasApprovalActions;

public function getApprovalActorId(): string|int
{
    return $this->getKey(); // Or any stable host-owned identifier.
}
```

Declare `implements ApprovalActor` on the model. The default Laravel principal resolver uses this method when present and falls back to the original authentication identifier for existing integrations. Custom principal resolvers must use the same identity convention. The trait is for authenticated HTTP execution; trusted background processing should use the application ports directly.

```php
$user->pendingApprovals();
$user->canApprove($approvalReference, 'SIGN_OFF');
$user->approve($approvalReference, 'SIGN_OFF', $commandKey);
$user->reject($approvalReference, 'SIGN_OFF', 'POLICY_REJECTED', $commandKey);
$user->returnApproval($approvalReference, 'SIGN_OFF', 'Correct the description.', $commandKey);
$user->deferApproval($approvalReference, 'SIGN_OFF', 'Review required.', $commandKey);
```

`$approvalReference` is the package-owned public reference returned by approval endpoints, not a host user or business entity key. Provide a stable idempotency key for writes. Rejection takes the existing reason code. The trait checks the model's actor identity against the authenticated context, resolves the workspace-scoped approval reference and calls guarded application ports. It performs direct-slot actions only; explicit delegated voting continues through the existing command. `canApprove` is an advisory read-only check: permissions, stage state and slot eligibility are rechecked under lock at execution time. An inbox page is not a definitive authorization grant.

## Schema and verification

A new standard creation migration adds `approval_managed_assignments`. The existing consolidated `approval_assignments` creation migration adds `position_actors`. This is a pre-release fresh-install schema change: existing installations must plan a non-destructive migration separately. Do not run `migrate:fresh` on production databases.

Run `vendor/bin/phpunit --filter ApprovalManagedAssignmentTest` and the complete package suite, including MySQL/PostgreSQL concurrency checks. No new environment keys are needed.
