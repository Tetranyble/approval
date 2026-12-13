# Testing and contributing changes

[Documentation home](README.md)

## Run package tests

```bash
composer install
cp .env.example .env
composer validate --strict
composer dump-autoload --optimize --strict-psr
composer test:unit
composer test:integration
composer test:feature
composer test
```

Orchestra Testbench supplies a Laravel application for integration tests. The GitHub Actions test matrix targets Laravel 12 with PHP 8.2–8.5 and Laravel 13 with PHP 8.3–8.5. The separate quality workflow checks Laravel 12 and 13 on PHP 8.4. See [quality checks](quality.md). Prior local validation (before migration consolidation and the new quality gates) on 2026-12-13 passed Composer validation and the complete PHPUnit suite: 249 tests and 1,182 assertions on PHP 8.4.6 with Laravel 12. Local validation does not substitute for observing the remote CI matrix.

## Test database

Default: in-memory SQLite. To run on PostgreSQL, create a disposable `approval_test` database and set the following in the package test environment:

```dotenv
APPROVAL_TEST_ALLOW_EXTERNAL_DB=true
APPROVAL_TEST_DB_CONNECTION=pgsql
APPROVAL_TEST_DB_HOST=127.0.0.1
APPROVAL_TEST_DB_PORT=5432
APPROVAL_TEST_DB_DATABASE=approval_test
APPROVAL_TEST_DB_USERNAME=approval_test
APPROVAL_TEST_DB_PASSWORD=
```

Provide real disposable credentials locally, never commit them. MySQL uses `mysql` and usually port 3306. Install the relevant PDO driver. External test names must end in `_test` or `_testing`. **RefreshDatabase can destroy data; never connect package tests to a production database.** Existing process environment variables take precedence over `.env` in the test bootstrap.

## Factories

Persistence models provide Eloquent factories via `HasFactory`. They create database fixtures, not legitimate business approvals. For example:

```php
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflow;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;

$workflow = ApprovalWorkflow::factory()->create();
$approval = Approval::factory()->forWorkflow($workflow)->create();
$stage = ApprovalStage::factory()->forApproval($approval)->create();
```

Use the inbound application port for real workflow behavior. Fixtures may omit the active workflow pointer, audit history or complete aggregate evidence; construct coherent parents and use unique slots/sequences as appropriate. Host tests using these factories may require Faker as a development dependency.

## Production verification matrix

| Scenario | Required result |
| --- | --- |
| Concurrent votes for one slot or actor | At most one committed decision per uniqueness boundary |
| Stale request storage version | Explicit conflict; no lost updates |
| Concurrent publication and retirement | Consistent active-version pointer; pinned history remains intact |
| Overlapping grants and revocation | No unauthorized or ambiguous authority |
| Denied command replay | Authorization remains enforced |
| Failure during transaction | No partial request, audit, outbox or receipt write |
| Workspace spoofing and private identifiers | No unauthorized read or mutation |
| Late expiry, veto, exception review | Valid state transition only; no bypass |
| Outbox lease expiration and crash | Stable key; duplicate-safe downstream behavior |
| Business handler crash after effect | Reconciliation/idempotency prevents repeated business effect |

Run independent process/connection tests on the target database. SQLite does not reproduce PostgreSQL or MySQL locking. The complete package suite has passed locally, but that result does not establish PostgreSQL/MySQL concurrency behavior. Record test commands and results for each release.
