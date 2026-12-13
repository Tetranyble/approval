# Database concurrency and transaction verification

The concurrency suite executes the real application services and Eloquent adapters in independent PHP/Testbench processes against a shared, disposable MySQL or PostgreSQL database. It supplements, rather than replaces, the ordinary PHPUnit suite. SQLite is not a substitute for row-locking verification.

## Safety and prerequisites

**Destructive tests:** the suite uses `migrate:fresh` before every test and `migrate:reset` afterward. Use an empty database exclusively dedicated to this package's tests. Never use a development database with important data, a shared testing database, or a production database. The existing test bootstrap requires an explicit external-database opt-in and a database name ending in `_test` or `_testing`. That naming check alone cannot establish that a database is disposable; the operator must ensure it is.

Apply the consolidated creation migrations before running this suite. Install Composer development dependencies and PHP's `pdo_mysql` or `pdo_pgsql`, plus the extensions required by PHPUnit. `Symfony Process` is provided by Laravel's dependencies. Run the suite serially, not with parallel PHPUnit runners against the same database.

## Run locally

For PostgreSQL, create a dedicated empty `approval_test` database and a dedicated test user with sufficient DDL privileges. Set the existing test configuration values in the shell:

```sh
export APPROVAL_TEST_ALLOW_EXTERNAL_DB=true
export APPROVAL_TEST_DB_CONNECTION=pgsql
export APPROVAL_TEST_DB_DATABASE=approval_test
export APPROVAL_TEST_DB_HOST=127.0.0.1
export APPROVAL_TEST_DB_PORT=5432
export APPROVAL_TEST_DB_USERNAME=approval
export APPROVAL_TEST_DB_PASSWORD='your-test-only-password'
vendor/bin/phpunit tests/Concurrency/ApprovalConcurrencyTest.php
```

For MySQL use `APPROVAL_TEST_DB_CONNECTION=mysql` and `APPROVAL_TEST_DB_PORT=3306`. Keep the engine's default transaction isolation, so tests exercise MySQL repeatable-read and PostgreSQL read-committed behaviour on their standard configurations. Use separate databases for simultaneous CI runs.

The usual integration tests can also run with these settings:

```sh
vendor/bin/phpunit --testsuite Integration
```

The concurrency suite is deliberately outside the ordinary PHPUnit suite discovery; it is invoked by explicit path. No production configuration keys are added. The private `APPROVAL_CONCURRENCY_WORKER_FILE` variable is set only by the test harness to identify the temporary worker input file; do not add it to application `.env` files.

## Scenarios

| Scenario | Required invariant |
| --- | --- |
| Two independent parallel approvals | Both slots recorded, one authorization, coherent audit/outbox sequence |
| Two votes for the same slot | Exactly one committed decision |
| Stale snapshot writers | One CAS succeeds, the other fails without overwriting |
| Identical submissions | One committed request and receipt; a later retry returns that request |
| Timeout and vote at deadline | Expired, no vote, one storage-version advance |
| Competing publishers | One immutable version and one publication event |
| Overlapping delegation grants | One grant and one audit event |
| General outbox claims | One active lease, strict ordering, expired-lease takeover |
| Business projection and claims | One durable execution and one active lease; approval status unchanged |
| Outbox write failure | Actual persisted rows roll back together; subsequent retry succeeds |

## How the test harness works

The parent creates committed fixtures, then starts two separate PHPUnit processes, each with a fresh Laravel application and its own database connection. A filesystem barrier waits for both workers. For selected scenarios a Laravel query listener pauses both processes immediately after the initial nonlocking receipt/draft lookup, before either transaction can proceed. This creates a reproducible read-before-write race rather than depending exclusively on random scheduling. For claim scenarios the barrier releases both workers immediately before their repository calls. CAS workers each load and release a committed snapshot before synchronizing their writes. The harness uses finite barrier/process/database lock timeouts, stops surviving workers on failure, and removes temporary inputs. Errors outside explicitly asserted business outcomes fail the tests.

The external database remains the source of truth: the parent asserts committed rows, audit sequences, counters, and lease tokens. No database mocks are used. Deterministic host permissions and clocks are test fixtures. One rollback case injects an exception after forwarding real outbox inserts to the actual persistence adapter.

## Known review findings and release gates

The test suite is a **verification gate**, not a claim that concurrent behavior is already correct. Source inspection identifies two especially important issues to check:

- Concurrent identical submissions can both miss the command receipt; a unique-key violation can roll back the losing transaction. The current test allows that outcome only for this specific scenario and requires a subsequent retry to return the committed request. A production API should translate the race into deterministic idempotent success or a defined retryable conflict rather than an unhandled 500.
- Under MySQL's default repeatable-read isolation, the initial nonlocking receipt lookup can establish a snapshot before the root row is locked. A later locking read of the parent can see newer committed state while ordinary child reads still see earlier rows. Similarly, a delegation overlap lookup after the scope lock can use an older snapshot. The parallel-vote and overlapping-grant tests intentionally assert the correct outcome and may expose these defects. Do not weaken the tests or change isolation merely to obtain a green build; investigate and correct the locking/read semantics or establish and test an explicit supported isolation contract.

Neither exact-once external effects nor worker crash recovery at every possible boundary is proved by these tests. Additional coverage is required for delegation revocation racing a delegated vote, concurrent different-version publication/retirement, deadlock retry policy, lease expiration while a slow external handler is still running, and multi-workspace isolation across real host authorization policies. Verify these before claiming production readiness.

The GitHub Actions workflow `database-concurrency.yml` provisions disposable MySQL 8.4 and PostgreSQL 16 services and runs the integration suite and dedicated concurrency suite. Both jobs must pass before a production release. A database test failure is a release blocker; report and fix the failure instead of suppressing it.
