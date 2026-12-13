# Security and workspace integrity

[Documentation home](README.md) · [Production operations](production.md)

## Database integrity

The consolidated pre-release creation migrations enforce workspace-scoped foreign keys for stages, votes, assignments, indexed slots, audit entries, veto and exception reviews, timeout actions, workflow heads and drafts, business executions and outbox redrives. A workflow publication pointer also references its own workflow key. Internal numeric primary keys remain private and public ULIDs are unchanged.

This is an update to the fresh-install schema, not a migration upgrade for an existing database. Do not run `migrate:fresh` on a live database. If a database already uses the previous schema, plan a forward upgrade and check existing data before installing the constraints.

## Host authorization and idempotency

- The HTTP principal resolver must derive the actor and workspace from authenticated, validated host context. A public UUID is not authorization.
- Existing-request commands lock and restore the request, invoke the relevant host authorization guard and only then consult an idempotency receipt. An exact replay still requires permission. The receipt must point to the same request. Submission replays must match the submitted workflow, subject, workspace and requester.
- `assertCanList` grants workspace-wide approval listing and `assertCanViewInbox` grants direct-actor inbox access. Do not grant these abilities to actors requiring narrower access unless the host replaces the read implementation with the appropriate row-level policy. Administrative LIST permissions are likewise workspace-wide (or workflow-wide if a workflow filter is supplied).
- Domain aggregates, write repositories and worker entry points are trusted internal interfaces. Do not expose them directly to untrusted callers. Business and message handlers must check their own authority and enforce external idempotency.

## Exact identifiers and collation

The package treats workspace, principal, request and workflow identifiers as case-sensitive strings. Use canonical identifiers without trailing whitespace across all host integrations. For MySQL, configure the **approval database and Laravel connection** with a case-sensitive, accent-sensitive, non-padding collation, such as `utf8mb4_0900_bin` on supported MySQL 8 releases, before creating the tables. For example, set the connection's `collation` to `utf8mb4_0900_bin` in the host `config/database.php`. Verify actual table/column collations using the database catalog; changing connection configuration alone does not alter existing columns. For PostgreSQL, use deterministic case-sensitive string comparison (not `citext` or nondeterministic case-insensitive collations) for identifiers.

Exact PHP comparisons provide defense in depth at selected public-ID and administrative lookup boundaries, as well as in approval snapshots and read projections. They are **not a substitute for correct database collation across every query, join, index, foreign key or worker**. An incompatible collation may reject legitimate distinct identifiers or make authorization lookups ambiguous; do not certify such a deployment as isolated. Host identifiers must have one canonical representation.

## Concurrency and database ownership

Existing-request commands acquire the parent lock before checking receipts. Mutable child state and in-transaction delegation evidence use current locking reads. Grant creation acquires the scope lock before inspecting the receipt and overlap. These changes address risks found in source review, but the multi-process tests must still execute on the target MySQL and PostgreSQL configurations. Concurrent identical submissions can still produce a unique constraint conflict; retry using the same key after rollback. Outer host transactions with older read snapshots, database deadlocks, revocation-versus-vote ordering, and publication-versus-submission races must be explicitly tested. Do not change the database isolation level just to obtain green tests.

A database principal with arbitrary write access can alter state or evidence. Application-level append-only interfaces and foreign keys are not tamper-proof storage. Restrict database credentials, administrative commands, backups and logs; use independent audit retention where required.

## Verification

Run:

```sh
vendor/bin/phpunit --filter ApprovalWorkspaceIntegrityTest
vendor/bin/phpunit --filter ApprovalApplicationServiceTest
vendor/bin/phpunit --filter ApprovalVetoReviewTest
vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit --testsuite Feature
```

Run the [concurrency suite](concurrency-testing.md) on disposable MySQL/PostgreSQL databases. The new regression cases target workspace FK enforcement, exact public and private lookup, unauthorized receipt probing, successful replay after stage advancement, and corrupted receipt routing. Schema compilation and direct SQLite constraint checks are not equivalent to full Testbench execution.
