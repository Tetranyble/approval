# Seed workflow definitions from configuration

The workflow catalog lets a consuming Laravel application maintain its workflow definitions in source control and publish them during deployment. It is disabled by default and never runs during installation, migration, or application boot.

## Configure the catalog

Publish `approval-config` if the main application has not already done so. Add definitions to the `catalog` section of the host's `config/approval.php` (not the vendor copy):

```php
'catalog' => [
    'enabled' => env('APPROVAL_CATALOG_ENABLED', false),
    'actor_id' => env('APPROVAL_CATALOG_ACTOR_ID', 'system:approval-seed'),
    'workspaces' => [
        'airvend' => [
            [
                'workflow_key' => 'PAYMENT_REQUISITION',
                'version_id' => 'v1',
                'stages' => [
                    [
                        'key' => 'SIGN_OFF',
                        'depends_on' => [],
                        'authorization' => ['mode' => 'MANUAL'],
                        'decision' => ['type' => 'ALL'],
                        'assignment' => ['strategy' => 'GROUP', 'name' => 'REQUISITION_SIGNERS'],
                        'coordination' => 'PARALLEL',
                        'rejection' => [['type' => 'ANY_REJECT']],
                        'timeout' => [],
                        'delegation' => 'DISABLED',
                        'sod' => [],
                        'requester_auto_sign' => true,
                        'revision_policy' => 'PRESERVE_UNCHANGED',
                        'allow_defer' => false,
                        'allow_cancel' => false,
                        'allow_abstain' => false,
                        'require_rejection_reason' => true,
                    ],
                ],
            ],
        ],
    ],
],
```

The workspace key supplies `workspace_id`. Do not repeat it inside definitions. Declare one version per workflow key per workspace. Any normal compiler-supported stage definition is accepted. The compiler still enforces the host's registered rules and governance requirements. This example needs a runtime provider that supplies the request-specific `REQUISITION_SIGNERS` group; seeding does not create users, roles or groups.

Enable the catalog explicitly in the host environment:

```dotenv
APPROVAL_CATALOG_ENABLED=true
APPROVAL_CATALOG_ACTOR_ID=system:approval-seed
```

Refresh Laravel's configuration cache after editing it. Run migrations first, using the same connection as the package repositories.

## Add missing definitions

```bash
php artisan approval:seed
```

This mode publishes missing versions and makes newly published versions active. Identical existing versions are not duplicated. If an existing matching version is inactive or superseded, additive seeding leaves its active pointer unchanged. Workflows omitted from the catalog remain available.

## Synchronize definitions

```bash
php artisan approval:seed --sync
```

Sync also activates an explicitly declared, previously published matching version when it is not current (including an intentional rollback to a prior version). It retires active versions previously published or activated by this catalog when their workflow key is no longer declared in that workspace. Retirement clears the active pointer; it does not delete the immutable published definition or any approval, vote, draft or historical evidence. Requests already pinned to a retired version continue using that version.

An active version published independently through the administration API is not detached merely because it is absent from the catalog. A matching already-active manually published version is not automatically adopted by the catalog. Publishing a new manual version of a seeded workflow also protects that new version from catalog detachment. Catalog ownership is derived from `VERSION_SEEDED` and `VERSION_SEED_ACTIVATED` administrative audit records, so retain those records.

Both commands may be restricted to one explicitly configured workspace:

```bash
php artisan approval:seed --workspace=airvend
php artisan approval:seed --sync --workspace=airvend
```

Removing an entire workspace from `workspaces` does not synchronize that workspace. To detach all catalog-managed active workflows for a workspace, keep its key with an explicit empty list and run sync. An entirely empty catalog is a no-op.

## Versioning and deployment

Changing the contents of an already published version is an error, even in sync mode. Increment `version_id` instead. A version that conflicts with a separately created draft is also rejected; publish or resolve the draft through the administration API first. The entire selected catalog is compiled before writes, and database changes and audit entries are committed in one transaction. Any conflict aborts the run. Repeated successful runs do not create duplicate versions or audit entries.

The command is a trusted deployment/console operation, not an HTTP endpoint or an end-user action. The configured actor is an audit identity, not an authentication credential. It deliberately does not require a logged-in administrator or bypass the HTTP guards for ordinary management requests. Restrict execution and config changes to deployment operators. The seeder uses the same workflow-head lock as administrative publication. Serialize catalog deployment runs and avoid concurrent catalog edits or manual publication during synchronization; a whole-workspace catalog scan is not a workspace-wide lock.

The output reports published, activated, unchanged, retained and detached counts. A failure produces a nonzero exit code. Use additive seeding in routine deployment; use sync intentionally when the reviewed catalog should retire previously managed workflows.

For a host application that prefers a Laravel database seeder, call the inbound `ApprovalWorkflowSeeder` port with the configured workspace map, audit actor and sync flag. That port is a trusted application operation: the console opt-in check does not automatically apply to direct calls. Do not expose it to arbitrary client input.
