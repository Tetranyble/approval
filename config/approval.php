<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Persistence
    |--------------------------------------------------------------------------
    |
    | APPROVAL_PERSISTENCE_CONNECTION: null means the application's default
    | database connection (database.default, normally selected by
    | Laravel's DB_CONNECTION environment variable). The approval
    | repositories, transactions, and migrations must use the same connection.
    |
    */
    'persistence_connection' => env('APPROVAL_PERSISTENCE_CONNECTION', null),

    /*
    |--------------------------------------------------------------------------
    | Workspace resolution
    |--------------------------------------------------------------------------
    |
    | legacy preserves existing explicit subject/HTTP integrations.
    | single uses one configured ID; multi requires a trusted host resolver.
    | For shared databases the subject ownership attribute is checked against
    | persisted data. Columnless tenants require a host ownership resolver.
    |
    */
    'workspace' => [
        'mode' => env('APPROVAL_WORKSPACE_MODE', 'legacy'),
        'id' => env('APPROVAL_WORKSPACE_ID'),
        'resolver' => null,
        'attribute' => env('APPROVAL_WORKSPACE_ATTRIBUTE', 'workspace_id'),
        'subject_resolver' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Workflow Catalog
    |--------------------------------------------------------------------------
    |
    | Set enabled to true and run approval:seed explicitly. No definitions are
    | published during boot or migration. Each workspace key owns a list of
    | ordinary workflow definitions, omitting workspace_id (inherited here).
    | The --sync flag retires omitted catalog-managed active versions only.
    | Keep an explicit empty list to detach all catalog versions in a workspace.
    |
    */
    'catalog' => [
        'enabled' => env('APPROVAL_CATALOG_ENABLED', false),
        'actor_id' => env('APPROVAL_CATALOG_ACTOR_ID', 'system:approval-seed'),
        'workspaces' => [
            // 'workspace-id' => [
            //     [
            //         'workflow_key' => 'PAYMENT_REQUISITION',
            //         'version_id' => 'v1',
            //         'stages' => [/* complete stage definitions */],
            //     ],
            // ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP API
    |--------------------------------------------------------------------------
    |
    | All HTTP routes are disabled until explicitly enabled. The main
    | application must provide authentication, workspace resolution, and
    | authorization guards. Changing middleware does not remove that duty.
    |
    | APPROVAL_HTTP_MIDDLEWARE is a comma-separated list of middleware names.
    | The default is auth:api, matching the package's original configuration.
    |
    */
    'http' => [
        'enabled' => env('APPROVAL_HTTP_ENABLED', false),
        'workflow_administration_enabled' => env('APPROVAL_WORKFLOW_ADMIN_ENABLED', false),
        'delegation_administration_enabled' => env('APPROVAL_DELEGATION_ADMIN_ENABLED', false),
        'prefix' => env('APPROVAL_HTTP_PREFIX', 'api/approvals'),
        'middleware' => (static function (): array {
            $middleware = array_values(array_filter(
                array_map('trim', explode(',', (string) env('APPROVAL_HTTP_MIDDLEWARE', 'auth:api'))),
                static fn (string $name): bool => $name !== ''
            ));

            return $middleware === [] ? ['auth:api'] : $middleware;
        })(),
    ],

    /*
    |--------------------------------------------------------------------------
    | General Approval Event Outbox
    |--------------------------------------------------------------------------
    |
    | Requires a host-provided ApprovalEventPublisher. Settings control
    | retry attempts, initial backoff, and delivery claim lease duration.
    |
    */
    'general_outbox_max_attempts' => (int) env('APPROVAL_GENERAL_OUTBOX_MAX_ATTEMPTS', 8),
    'general_outbox_retry_seconds' => (int) env('APPROVAL_GENERAL_OUTBOX_RETRY_SECONDS', 60),
    'general_outbox_lease_seconds' => (int) env('APPROVAL_GENERAL_OUTBOX_LEASE_SECONDS', 120),

    /*
    |--------------------------------------------------------------------------
    | Approved Business Execution
    |--------------------------------------------------------------------------
    |
    | These settings apply to durable execution of authorized business
    | actions, not to the approval request's authorization state.
    |
    */
    'business_execution_max_attempts' => (int) env('APPROVAL_BUSINESS_EXECUTION_MAX_ATTEMPTS', 8),
    'business_execution_retry_seconds' => (int) env('APPROVAL_BUSINESS_EXECUTION_RETRY_SECONDS', 60),
    'business_execution_lease_seconds' => (int) env('APPROVAL_BUSINESS_EXECUTION_LEASE_SECONDS', 120),

    /*
    |--------------------------------------------------------------------------
    | Timeout Reminder and Escalation Delivery
    |--------------------------------------------------------------------------
    |
    | Applies to the timeout notification worker. Stage expiry deadlines
    | continue to be determined by the published workflow's timeout policy.
    |
    */
    'timeout_delivery_max_attempts' => (int) env('APPROVAL_TIMEOUT_DELIVERY_MAX_ATTEMPTS', 6),
    'timeout_retry_seconds' => (int) env('APPROVAL_TIMEOUT_RETRY_SECONDS', 60),
    'timeout_lease_seconds' => (int) env('APPROVAL_TIMEOUT_LEASE_SECONDS', 120),

    /*
    |--------------------------------------------------------------------------
    | Optional Laravel Event Bridge (host listener required)
    |--------------------------------------------------------------------------
    |
    | The general outbox remains authoritative. Bridge events are dispatched
    | by approval:outbox:dispatch, AFTER commit. Configure host event listeners
    | that durably enqueue or record notifications before acknowledging events.
    | A missing lifecycle listener causes retry instead of silent event loss.
    |
    */
    'events' => [
        'laravel_bridge_enabled' => env('APPROVAL_LARAVEL_EVENTS_ENABLED', false),
        'laravel_reminders_enabled' => env('APPROVAL_LARAVEL_REMINDERS_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Package-managed Laravel schedules
    |--------------------------------------------------------------------------
    |
    | Disabled by default to avoid duplicating manual schedules already
    | registered by an installed host application. Enable ONLY after removing
    | any matching host-managed schedule definitions. Laravel's schedule:run
    | still needs cron or schedule:work, and overlap locks need shared cache.
    |
    */
    'scheduler' => [
        'enabled' => env('APPROVAL_SCHEDULE_ENABLED', false),
        'timeouts_process' => env('APPROVAL_SCHEDULE_TIMEOUTS_PROCESS', true),
        'timeouts_deliver' => env('APPROVAL_SCHEDULE_TIMEOUTS_DELIVER', true),
        'business_execute' => env('APPROVAL_SCHEDULE_BUSINESS_EXECUTE', true),
        'outbox_dispatch' => env('APPROVAL_SCHEDULE_OUTBOX_DISPATCH', true),
        'batch_limit' => (int) env('APPROVAL_SCHEDULE_BATCH_LIMIT', 100),
        'overlap_minutes' => (int) env('APPROVAL_SCHEDULE_OVERLAP_MINUTES', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Standalone Package Tests (not production connection settings)
    |--------------------------------------------------------------------------
    |
    | These keys document every package test environment override in one
    | place. tests/TestCase.php reads the environment at test bootstrap time,
    | before the test application's configuration is available.
    |
    | A non-SQLite test database must be disposable, explicitly opted into,
    | and named with the _test or _testing suffix; see tests/TestCase.php.
    |
    | APP_ENV and APP_DEBUG belong to Laravel's config/app.php and are not
    | independently owned or overridden by this package.
    |
    */
    'testing' => [
        'allow_external_db' => env('APPROVAL_TEST_ALLOW_EXTERNAL_DB', false),
        'connection' => env('APPROVAL_TEST_DB_CONNECTION', 'sqlite'),
        'database' => env('APPROVAL_TEST_DB_DATABASE', ':memory:'),
        'host' => env('APPROVAL_TEST_DB_HOST', '127.0.0.1'),
        'port' => env('APPROVAL_TEST_DB_PORT',
            env('APPROVAL_TEST_DB_CONNECTION', 'sqlite') === 'pgsql' ? 5432 : 3306
        ),
        'username' => env('APPROVAL_TEST_DB_USERNAME', ''),
        'password' => env('APPROVAL_TEST_DB_PASSWORD', ''),
    ],
];
