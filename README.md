# Tetranyble Approval

[![CircleCI](https://dl.circleci.com/status-badge/img/gh/Tetranyble/approval/tree/main.svg?style=svg)](https://dl.circleci.com/status-badge/redirect/gh/Tetranyble/approval/tree/main)

A configurable approval workflow engine for Laravel applications, built with Domain-Driven Design and Hexagonal Architecture.

Use Approval to govern requests such as loans, payments, procurement, requisitions and administrative changes without embedding approval logic in each business module. Define who may approve, how decisions are combined, when stages advance, and what happens when a request is rejected or expires. Your application retains ownership of identity, permissions, business data and execution.

## Background

I originally developed this approval engine in Java at Boctrust Microfinance Bank Limited. When I realized I would need the same implementation again, I ported it to PHP and made it a reusable package. It is now available for anyone to use. If you find it helpful, please give the repository a star on GitHub.

## Features

- Versioned, configurable workflows with dependent and conditional stages.
- Individual, role, group, hierarchy and dynamic approver assignment; sequential and parallel coordination.
- Any-one, unanimous, threshold, weighted and composite decision strategies.
- Delegation, veto reviews, automated exception reviews and separation of duties.
- Durable timeout reminders, escalation and expiry.
- Workspace-scoped persistence, public ULIDs, command idempotency and audit history.
- Optional HTTP API, approval inbox and workflow/delegation administration.
- Fluent subject submission, resubmission and status queries; authenticated actor actions.
- Transactional outbox, Laravel event hooks and separate business execution handlers.

## Requirements

- PHP 8.2 or newer, subject to the selected Laravel version's PHP requirements.
- Laravel 12 or 13 (declared Composer compatibility; verify your chosen combination).
- A supported relational database and corresponding PDO driver. SQLite is the default package test database; validate locking on the MySQL or PostgreSQL version used in production.
- Host-provided authorization and trusted business-context adapters.

## Installation

Once the package is published to Packagist and a compatible release is tagged:

```bash
composer require tetranyble/approval
```

Before Packagist publication, see [installing from Git](docs/installation.md#installing-from-git). Laravel discovers the package's service provider automatically.

```bash
php artisan vendor:publish --tag=approval-config
php artisan migrate
```

The HTTP API, package-managed scheduler and Laravel event bridge are disabled by default. Configure your host adapters before enabling them. See [installation and setup](docs/installation.md) for the complete sequence.

## Quick start

1. Register the optional host integration provider and implement the authorization, workspace and runtime-data contracts.
2. Define a workflow, validate its policies, and publish an immutable version.
3. Submit a business entity for approval through the application port or HTTP API.
4. Record authorized decisions and let the workflow advance. Use event listeners to notify actors and an idempotent business handler to act on authorization.

The application API accepts trusted server-side identifiers:

```php
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;

$result = app(ApprovalApplication::class)->submit(new SubmitApproval(
    workspaceId: $workspaceId,
    workflowKey: 'PURCHASE_APPROVAL',
    subjectType: 'purchase_order',
    subjectId: $purchaseOrderId,
    actorId: $authenticatedActorId,
    commandKey: $idempotencyKey,
));
```

The workflow must already be published and the identifiers must come from verified host context. The result contains the application request identifier and authorization status. Use the HTTP API or the public-ID repository when generating public links; never expose internal request IDs.

For Eloquent models implementing `ApprovalSubject` and using `HasApprovals`, the optional host integration kit exposes:

```php
$result = $requisition->submitForApproval($commandKey);
$status = $requisition->approvalStatus();
$latest = $requisition->latestApproval();
// When returned/deferred, after saving the revised business record:
$next = $requisition->resubmitForApproval($revisionCommandKey);
// Authenticated assigned actor (HasApprovalActions):
$user->approve($next->requestId, 'SIGN_OFF', $decisionCommandKey);
```

The model-level result contains a package-owned public ULID in `requestId`; host IDs remain opaque. See [subject fluent API](docs/subject-fluent-api.md) for the trusted runtime and authorization setup.

Follow the [first workflow walkthrough](docs/quickstart.md) for a complete configuration and submission example.

## Documentation

| Guide | What it covers |
| --- | --- |
| [Installation](docs/installation.md) | Dependencies, discovery, configuration, migrations and setup |
| [First workflow](docs/quickstart.md) | Draft, publish, submit, vote and inspect |
| [Workflow configuration](docs/workflow-configuration.md) | All nine policy categories and compiler constraints |
| [Workflow seeding](docs/workflow-seeding.md) | Publish and synchronize host-defined workflow catalogs |
| [Host integration](docs/host-integration-kit.md) | Authorization, workspace, business facts and model helpers |
| [Subject fluent API](docs/subject-fluent-api.md) | Submission, resubmission, status and business-model contracts |
| [HTTP API](docs/public-approval-api.md) | Public ULIDs, commands, query and management endpoints |
| [Governance administration](docs/veto-and-workflow-administration.md) | Veto clearance and immutable workflow publication |
| [Delegation and business execution](docs/delegation-administration-and-business-execution.md) | Authority grants and execution handlers |
| [Requester signatures and revisions](docs/approval-revisions.md) | Auto-sign, return, deferral, resubmission and retained evidence |
| [Events and scheduling](docs/approval-events-and-scheduling.md) | Notifications, listeners, worker commands and scheduler |
| [Configuration reference](docs/approval-environment-configuration.md) | All environment keys and defaults |
| [Production operations](docs/production.md) | Deployment, retries, monitoring, recovery and release checks |
| [Architecture](docs/architecture.md) | Layers, invariants and delivery guarantees |
| [Testing](docs/testing.md) | Unit, integration, feature and concurrency verification |

## Development

```bash
git clone https://github.com/Tetranyble/approval.git
cd approval
composer install
cp .env.example .env
composer test
composer quality
```

Tests use Orchestra Testbench. The default SQLite database is disposable; never run destructive integration tests against a live application database.

Local validation on 2026-12-13 passed `composer quality` on PHP 8.4.6 with Laravel 12: Composer validation, optimized autoload generation, Pint, Deptrac, architecture tests, PHPStan, PHPUnit (320 tests and 1,994 assertions), and Composer audit. The MySQL 8.0.34 and PostgreSQL 17.11 concurrency suites both passed (10 tests and 102 assertions each), and their integration suites both passed (145 tests and 812 assertions each; 22 SQLite-specific tests skipped). Development tooling includes Laravel Pint, which requires PHP 8.3 or newer; the package runtime requirement remains PHP 8.2. See [quality checks](docs/quality.md) for static analysis, architecture checks and CI.

## Contributing and support

Read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a change. Report reproducible defects via [GitHub Issues](https://github.com/Tetranyble/approval/issues). Report security concerns using [SECURITY.md](SECURITY.md).

## Release status and license

This documentation describes the current implementation. Production suitability depends on the host's security adapters, integration tests and database concurrency verification; the package does not claim certification or exactly-once external effects.

See the [maintainer release checklist](docs/release-checklist.md). This package is released under the [MIT License](LICENSE).

Managed approver positions and actor actions: [integration guide](docs/managed-assignments.md).

## Workspace resolution

Configure single-workspace or multi-tenant operation once. See [Workspace resolution and tenancy](docs/workspace-resolution.md) for configuration, host context, persisted ownership, worker integration, and database layout limits. Existing applications retain legacy behavior until they opt in.
