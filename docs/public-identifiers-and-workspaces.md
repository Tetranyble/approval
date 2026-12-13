# Public ULIDs and workspace ownership

[Documentation home](README.md)

All persisted approval records use **package-local** public ID support, with no
Kinship or host-provided ULID trait dependency:

- `Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable`
- `Tetranyble\Approval\Application\Identity\PublicUuid`

## Schema

Migration `2026_12_13_000015_add_public_ulids_and_workspace_scope.php`
introduces the following columns on the existing approval tables; later tables follow the same convention:

```php
$table->ulid('uuid')->unique();
$table->string('workspace_id', 191);
```

The migration retains existing private numeric primary keys and foreign keys.
Existing `tenant_id` columns on scope-owning tables are renamed to `workspace_id`.
The `uuid` column is the public identifier, **not** the primary key.

## Eloquent model behavior

Approval persistence models use the package's own trait:

```php
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

use Uuidable;
```

The trait creates a canonical uppercase ULID automatically if none is supplied,
validates manually supplied ULIDs when creating, validates changed ULIDs on
update, and uses `uuid` as the Eloquent route key.

**Mass-assignment safeguard:** The provided trait was adapted slightly for the
package's models, which use `$guarded = ['id']` and no `$fillable`. For those
models it does not call `mergeFillable(['uuid'])`, because that would make only
`uuid` mass assignable. Models declaring an explicit `$fillable` still merge
`uuid` as in the supplied trait. This preserves all existing factory/repository
writes without compromising ULID validation.

Query Builder inserts bypass Eloquent model events, so repository adapters use
`PublicColumns::forWorkspace()` to set `uuid` and `workspace_id` explicitly.
Both call the same `PublicUuid` validator.

## API contract

- `/api/approvals/{uuid}` accepts a canonical uppercase approval ULID; private
  numeric primary keys and internal domain request IDs are not accepted.
- Every lookup is workspace-scoped using the authenticated host principal.
- Request payloads cannot provide `workspace_id`, `uuid`, private request ID,
  `actor_id`, or stage status.
- Public responses expose `uuid` and approved fields only; private keys,
  storage versions, internal business subject IDs and raw audit payloads are excluded.
- Inbox/history/search page cursors use public ULIDs.

## Install and verify

No separate `tetranyble/kinship` package is necessary. After installation, run the relevant tests:

Run PHPUnit commands from a package checkout with its development dependencies installed; run Artisan commands from the host application.

```bash
composer dump-autoload
vendor/bin/phpunit --filter=PublicUuidTest
vendor/bin/phpunit --filter=ApprovalPublicUuidIntegrationTest
vendor/bin/phpunit --filter=ApprovalPublicIdApiTest
```

Run migration and database-backed tests on your application's database driver
(PostgreSQL/MySQL as appropriate). PHP lint does not establish migration or
Eloquent-hook correctness.
