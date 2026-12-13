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

Follow the [first workflow walkthrough](docs/quickstart.md) for a complete configuration and submission example.

## Documentation

| Guide | What it covers |
| --- | --- |
| [Installation](docs/installation.md) | Dependencies, discovery, configuration, migrations and setup |
| [First workflow](docs/quickstart.md) | Draft, publish, submit, vote and inspect |
| [Workflow configuration](docs/workflow-configuration.md) | All nine policy categories and compiler constraints |
| [Host integration](docs/host-integration-kit.md) | Authorization, workspace, business facts and model helpers |
| [HTTP API](docs/public-approval-api.md) | Public ULIDs, commands, query and management endpoints |
| [Governance administration](docs/veto-and-workflow-administration.md) | Veto clearance and immutable workflow publication |
| [Delegation and business execution](docs/delegation-administration-and-business-execution.md) | Authority grants and execution handlers |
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
```

Tests use Orchestra Testbench. The default SQLite database is disposable; never run destructive integration tests against a live application database.

Latest local validation (2026-12-13) passed `composer validate --no-check-publish` and the full PHPUnit suite: 249 tests and 1,182 assertions on PHP 8.4.6 with Laravel 12. Development tooling includes Laravel Pint, which requires PHP 8.3 or newer; the package runtime requirement remains PHP 8.2.

## Contributing and support

Read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a change. Report reproducible defects via [GitHub Issues](https://github.com/Tetranyble/approval/issues). Report security concerns using [SECURITY.md](SECURITY.md).

## Release status and license

This documentation describes the current implementation. Production suitability depends on the host's security adapters, integration tests and database concurrency verification; the package does not claim certification or exactly-once external effects.

See the [maintainer release checklist](docs/release-checklist.md). This package is released under the [MIT License](LICENSE).
