# Installation and setup

[Documentation home](README.md)

## Requirements

The Composer manifest requires PHP `^8.2` and Illuminate components `^12.0 || ^13.0`. Laravel 13 requires PHP 8.3, so PHP 8.2 hosts should resolve Laravel 12. Use Composer 2 and the PDO driver for your database. Package development additionally uses PHPUnit, Orchestra Testbench, Faker, phpdotenv and Laravel Pint; Pint requires PHP 8.3 or newer.

## Installing from Git

After the source is pushed to `https://github.com/Tetranyble/approval`, add the VCS repository to the host application's Composer configuration if Packagist publication has not yet happened:

```bash
composer config repositories.tetranyble-approval vcs https://github.com/Tetranyble/approval
```

Install a compatible tagged release with `composer require tetranyble/approval`. For an explicitly experimental branch, use the branch's actual Composer dev constraint (for example `dev-main` only if the branch is named `main`). Pin a release or commit for production. Do not relax the host's global minimum-stability merely to install this package.

## Register providers and configuration

Composer discovers `Tetranyble\Approval\Infrastructure\Providers\ApprovalServiceProvider`. If discovery is disabled, register it explicitly in `bootstrap/providers.php`. The provider merges configuration, loads migrations and registers Artisan commands. It conditionally registers API routes and schedules.

```bash
php artisan vendor:publish --tag=approval-config
```

Do not use `--force` on an existing customized configuration without reviewing the diff. The package uses Laravel's default database connection unless `APPROVAL_PERSISTENCE_CONNECTION` is set to a named connection. Keep all approval tables and repositories on the same connection; confirm migrations target that connection.

```bash
php artisan migrate --pretend
php artisan migrate
```

For a dedicated connection, inspect migrations and pass the appropriate `--database` option where necessary. Verify the schema on the actual selected connection. Existing installations must follow [upgrade precautions](production.md#upgrading).

## Configure the host

Register `Tetranyble\Approval\Infrastructure\Providers\ApprovalHostIntegrationServiceProvider` explicitly if you want the supplied permission-backed guards and model helpers. Implement the trusted permission source, runtime provider and (for HTTP) workspace resolver. See [host integration](host-integration-kit.md).

Register any automated rule versions, dynamic assignment resolvers, custom rejection policies, escalation and exception-review handlers with the compiler and corresponding runtime evaluators. The default compiler does not authorize arbitrary custom keys.

## Enable only configured capabilities

```dotenv
APPROVAL_HTTP_ENABLED=true
APPROVAL_WORKFLOW_ADMIN_ENABLED=true
APPROVAL_DELEGATION_ADMIN_ENABLED=true
APPROVAL_HTTP_MIDDLEWARE=auth:api
```

Use the guard actually configured in your Laravel application. Keep management routes disabled unless needed. Choose your event publisher or the optional Laravel bridge, implement listeners, then enable only the worker schedules whose host integrations are ready.

```bash
php artisan config:clear
php artisan route:list --path=api/approvals
php artisan approval:diagnose
php artisan schedule:list
```

A diagnostic check is not a security audit: it inspects selected bindings, tables and listener registrations, not their correctness. See [production operations](production.md) before deployment.
