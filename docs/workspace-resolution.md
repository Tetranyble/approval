# Workspace resolution and tenancy

The core application ports and persisted records always carry explicit workspace IDs. Configure the Laravel integration boundary once; a host `Workspace` model is not required or imported by the package. Register `ApprovalHostIntegrationServiceProvider` for the default authenticated principal and subject APIs, and retain your trusted permission authorizer, runtime provider and actor directory. Workspace resolution is not permission or membership authorization.

## Single-workspace deployment

```dotenv
APPROVAL_WORKSPACE_MODE=single
APPROVAL_WORKSPACE_ID=airvend
```

No workspace column or per-model override is required. A persisted model with the `HasApprovals` trait resolves the configured ID. If its ownership column exists, its persisted value must match the configured ID. The default HTTP principal uses the same ID, so a separate HTTP workspace resolver is unnecessary. Missing or malformed IDs fail closed. Use a stable ID that matches existing workflow definitions, assignment records and approval history; changing configuration does not migrate data.

```php
class Requisition extends Model implements ApprovalSubject
{
    use HasApprovals;

    public function approvalWorkflowKey(): string
    {
        return 'PAYMENT_REQUISITION';
    }
}
```

## Multi-tenant deployment

```dotenv
APPROVAL_WORKSPACE_MODE=multi
APPROVAL_WORKSPACE_ATTRIBUTE=workspace_id
```

Implement `Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver` in your host. The resolver must obtain the workspace already established and authorized by host middleware, never a raw header, route parameter or request-body value. For example, if your host binds the current `Workspace` model per request or job:

```php
<?php

namespace App\Approval;

use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver;

class WorkspaceResolver implements ApprovalWorkspaceResolver
{
    public function resolve(): string|int
    {
        if (! app()->bound(Workspace::class)) {
            throw new AuthorizationException('No active workspace');
        }

        $workspace = app(Workspace::class);
        if (! $workspace->exists || $workspace->getKey() === null) {
            throw new AuthorizationException('No valid active workspace');
        }

        return $workspace->getKey();
    }
}
```

This is illustrative: your host must bind the current **authorized** Workspace, not merely an auto-resolved empty model. Either configure the class in `config/approval.php`:

```php
'workspace' => [
    'mode' => env('APPROVAL_WORKSPACE_MODE', 'legacy'),
    'id' => env('APPROVAL_WORKSPACE_ID'),
    'resolver' => \App\Approval\WorkspaceResolver::class,
    'attribute' => env('APPROVAL_WORKSPACE_ATTRIBUTE', 'workspace_id'),
    'subject_resolver' => null,
],
```

or bind the port in your host service provider:

```php
$this->app->scoped(ApprovalWorkspaceResolver::class, WorkspaceResolver::class);
```

A container binding takes precedence over the configured resolver class in multi mode. Single mode always uses its configured ID. The package context does not retain the result between calls. The host must ensure its own context is scoped to the request/job lifecycle, and not retain a tenant in a mutable process-wide singleton or static property. Missing multi context never falls back to the single workspace ID. Integer `42` normalizes to `'42'`; `'0042'` remains distinct. Use case-sensitive/non-padding identifier storage as required by the package's existing identifier conventions.

### Subject ownership

For shared-database tenancy, the trait verifies the model has a persisted, unchanged primary key and an unchanged ownership attribute, then checks the row using the active workspace and host query scopes. Cross-workspace records, dirty ownership and stale records are rejected. Configure `attribute` if the host uses a different column. Use stable/immutable subject ownership; the host must control subject reparenting and concurrent updates. Retain workspace-scoped runtime loaders and authorization guards, particularly when using the lower-level explicit application ports. The package cannot make separate host and approval database operations atomic.

For ownership through a relationship, or a tenant database with no workspace column, implement the infrastructure contract `Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalSubjectOwnershipResolver`:

```php
interface ApprovalSubjectOwnershipResolver
{
    public function resolve(\Illuminate\Database\Eloquent\Model $subject): string|int;
}
```

Configure `workspace.subject_resolver` with your adapter class or bind the interface. Your adapter must establish persisted ownership independently, including checking the model/connection is genuinely associated with that workspace and was not retained from a different tenant. Return that owner, not simply the current active workspace. The package compares it against the active context. If no ownership attribute or trusted adapter is available in multi mode, the trait denies the operation. Custom `approvalWorkspaceId()` overrides are still supported; those host implementations own persisted ownership verification, and fluent/HTTP boundaries check the active workspace.

### HTTP and actor actions

All package HTTP controllers and `HasApprovalActions` continue to use `ApprovalHttpContext`. The default principal resolves the configured workspace or the validated current workspace; an overridden principal resolver must return a matching workspace in single/multi mode. The actor ID is taken from authentication and existing guards still decide whether that actor is permitted to submit, vote, view, manage assignments, etc. Route middleware must initialize tenant context and authenticate before the approval controllers run. Explicit application commands intentionally retain workspace IDs and rely on trusted callers and guards rather than implicit HTTP state.

### Queues, console and workers

Establish tenant context from trusted job data before querying tenant models or invoking fluent subject methods. Restore/clear it in `finally` (including exceptions). `HasApprovals` supports the existing explicit trusted actor for console operations; `HasApprovalActions` still requires an authenticated principal, so automated actors use the explicit guarded application commands. For instance:

```php
$hostTenancy->run($this->workspaceId, function () {
    $subject = Requisition::query()->where('workspace_id', $this->workspaceId)
        ->findOrFail($this->subjectId);
    $subject->submitForApproval($this->commandKey, actorId: $this->actorId);
});
```

`$hostTenancy->run()` illustrates a host-provided scoped execution function, not a package API. It must authorize the operation, activate the requested context and restore it after completion. Do not use an untrusted actor ID from job input.

Central approval workers may process different workspaces in one batch. If you extend `AbstractSubjectApprovalRuntimeProvider`, override its optional `withinWorkspace()` hook to initialize the trusted workspace for the complete subject load and facts computation when running in background. Do not silently switch an authenticated request into another workspace. The default implementation uses the existing context.

```php
protected function withinWorkspace(string $workspaceId, \Closure $operation): mixed
{
    // Illustrative host service: reject mismatched HTTP context; otherwise
    // establish the workspace for a trusted background operation and restore it.
    return $this->hostTenancy->runApprovalRuntime($workspaceId, $operation);
}
```

The existing timeout, delivery and outbox worker APIs carry explicit workspace IDs. Notification and business-action handlers are host integrations and must restore the event's trusted workspace before touching tenant data. The package does not automatically enumerate tenants, switch databases or modify the host tenancy framework.

## Database layout

Single-workspace and shared approval-database deployments use the existing `approval.persistence_connection` and `workspace_id` isolation. Tenant-specific business databases can coexist with a central approval database if the host resolves subject ownership and data connections correctly. A database-per-tenant **approval store** requires deployment-specific setup of connections, per-tenant migrations, transactions, worker scheduling and locks. Automatic per-tenant approval connection switching and a cross-tenant worker orchestrator are not implemented here; do not treat that deployment strategy as verified. Prefer a fixed central approval connection where possible.

## Existing deployments

`legacy` is the default to preserve compatibility with published configuration and existing custom `ApprovalHttpWorkspaceResolver` implementations. In legacy mode the subject trait reads its configured ownership attribute (default `workspace_id`) and the default HTTP principal uses the existing HTTP-specific resolver. No default workspace is silently introduced. Opt into `single` or `multi` explicitly. No migrations are needed for this change.

Run `php artisan approval:diagnose` for config/binding checks. It cannot prove host authorization, workspace switching or database isolation. Run `vendor/bin/phpunit --filter='ApprovalWorkspaceResolutionTest|ApprovalSubjectFluentApiTest'` and the complete package test suite before deployment.
