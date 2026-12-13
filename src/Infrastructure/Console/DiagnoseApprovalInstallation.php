<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalDelegationAdministrationGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;
use Tetranyble\Approval\Application\Port\Out\ApprovalExceptionReviewGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\ApprovalVetoAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver;
use Tetranyble\Approval\Application\Port\Out\TimeoutReminderSender;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpWorkspaceResolver;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalActionRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalExceptionReviewRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalLifecyclePublished;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalReminderDue;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalVetoReviewRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalSubjectOwnershipResolver;
use Tetranyble\Approval\Infrastructure\Providers\ApprovalHostIntegrationServiceProvider;
use Throwable;

/** Read-only deployment checks; never instantiate or invoke host approval handlers. */
class DiagnoseApprovalInstallation extends Command
{
    protected $signature = 'approval:diagnose {--json : Print machine-readable findings} {--strict : Fail on warnings too} {--workers : Check manually managed delivery workers as well}';

    protected $description = 'Inspect approval schema, configuration, host bindings, event listeners and package schedules';

    /** @var list<array{check:string,status:string,detail?:string}> */
    private array $checks = [];

    public function handle(): int
    {
        $this->checks = [];
        $this->checkConfiguration();
        $this->checkBindings();
        $this->checkSchema();
        $this->checkListeners();
        $this->checkSchedules();

        if ($this->option('json')) {
            $this->line(json_encode($this->checks, JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Check', 'Status', 'Detail'], array_map(
                static fn (array $check): array => [$check['check'], $check['status'], $check['detail'] ?? ''], $this->checks
            ));
        }
        $failures = $this->option('strict') ? ['MISSING', 'ERROR', 'WARNING'] : ['MISSING', 'ERROR'];

        return array_filter($this->checks, static fn (array $check): bool => in_array($check['status'], $failures, true)) === []
            ? self::SUCCESS : self::FAILURE;
    }

    private function checkConfiguration(): void
    {
        $mode = config('approval.workspace.mode', 'legacy');
        $this->add('config:workspace.mode', in_array($mode, ['legacy', 'single', 'multi'], true) ? 'OK' : 'ERROR');
        if ($mode === 'single') {
            try {
                HostReference::workspace(config('approval.workspace.id'));
                $this->add('config:workspace.id', 'OK');
            } catch (\InvalidArgumentException) {
                $this->add('config:workspace.id', 'ERROR', 'Single mode requires a valid workspace ID.');
            }
        }
        if ($mode === 'multi') {
            $resolver = config('approval.workspace.resolver');
            $valid = $this->laravel->bound(ApprovalWorkspaceResolver::class) ||
                (is_string($resolver) && is_a($resolver, ApprovalWorkspaceResolver::class, true));
            $this->add('config:workspace.resolver', $valid ? 'OK' : 'MISSING', 'Trusted host context must be initialized per operation.');
        }
        $attribute = config('approval.workspace.attribute', 'workspace_id');
        $this->add('config:workspace.attribute', is_string($attribute) && trim($attribute) !== '' ? 'OK' : 'ERROR');
        $owner = config('approval.workspace.subject_resolver');
        if ($owner !== null) {
            $this->add('config:workspace.subject_resolver', $this->laravel->bound(ApprovalSubjectOwnershipResolver::class) ||
                (is_string($owner) && is_a($owner, ApprovalSubjectOwnershipResolver::class, true)) ? 'OK' : 'ERROR');
        }
        foreach (['general_outbox', 'business_execution', 'timeout'] as $worker) {
            $attempts = $worker === 'timeout' ? 'timeout_delivery_max_attempts' : $worker.'_max_attempts';
            // General outbox has upper bounds; the other workers accept larger retry settings.
            $this->checkInteger($attempts, $worker === 'timeout' ? 6 : 8, 1, $worker === 'general_outbox' ? 100 : PHP_INT_MAX);
            $this->checkInteger($worker.'_retry_seconds', 60, 1, $worker === 'general_outbox' ? 3600 : PHP_INT_MAX);
            // All three persistence claim adapters enforce this range.
            $this->checkInteger($worker.'_lease_seconds', 120, 10, 3600);
        }
        $this->checkInteger('scheduler.batch_limit', 100, 1, 1000);
        $this->checkInteger('scheduler.overlap_minutes', 10, 1, 1440);
        foreach ([
            'http.enabled' => false, 'http.workflow_administration_enabled' => false,
            'http.delegation_administration_enabled' => false,
            'events.laravel_bridge_enabled' => false, 'events.laravel_reminders_enabled' => false,
            'scheduler.enabled' => false, 'scheduler.timeouts_process' => true,
            'scheduler.timeouts_deliver' => true, 'scheduler.business_execute' => true,
            'scheduler.outbox_dispatch' => true,
        ] as $key => $default) {
            $this->add('config:'.$key, is_bool(config('approval.'.$key, $default)) ? 'OK' : 'ERROR', 'Must be a boolean.');
        }
        if (config('approval.http.enabled', false)) {
            $prefix = config('approval.http.prefix', 'api/approvals');
            $middleware = config('approval.http.middleware', ['auth:api']);
            $valid = is_array($middleware) && $middleware !== [];
            if ($valid) {
                foreach ($middleware as $name) {
                    $valid = $valid && is_string($name) && trim($name) !== '';
                }
            }
            $this->add('config:http.prefix', is_string($prefix) && trim($prefix, '/ ') !== '' ? 'OK' : 'ERROR');
            $this->add('config:http.middleware', $valid ? 'OK' : 'ERROR', 'Authentication and workspace authorization must be enforced by the host.');
        } elseif (config('approval.http.workflow_administration_enabled', false) || config('approval.http.delegation_administration_enabled', false)) {
            $this->add('config:http.administration', 'WARNING', 'Administration flags do not expose routes while the HTTP API is disabled.');
        }
        $connection = config('approval.persistence_connection');
        $this->add('config:persistence_connection', $connection === null || (is_string($connection) && trim($connection) !== '') ? 'OK' : 'ERROR');
    }

    private function checkInteger(string $key, int $default, int $min, int $max): void
    {
        $value = config('approval.'.$key, $default);
        $this->add('config:'.$key, is_int($value) && $value >= $min && $value <= $max ? 'OK' : 'ERROR',
            $max === PHP_INT_MAX ? 'Integer >= '.$min : 'Integer '.$min.'–'.$max);
    }

    private function checkBindings(): void
    {
        $http = (bool) config('approval.http.enabled', false);
        foreach ([
            ApprovalRuntimeProvider::class => true,
            ApprovalAccessGuard::class => true,
            ApprovalHttpPrincipalResolver::class => $http,
            ApprovalReadAccessGuard::class => $http,
            ApprovalExceptionReviewGuard::class => $http,
            ApprovalVetoAccessGuard::class => $http,
            WorkflowAdministrationGuard::class => $http && config('approval.http.workflow_administration_enabled', false),
            ApprovalDelegationAdministrationGuard::class => $http && config('approval.http.delegation_administration_enabled', false),
            ApprovalEventPublisher::class => $this->workerEnabled('outbox_dispatch') || config('approval.events.laravel_bridge_enabled', false),
            TimeoutReminderSender::class => $this->workerEnabled('timeouts_deliver') || config('approval.events.laravel_reminders_enabled', false),
        ] as $contract => $required) {
            $this->add('binding:'.class_basename($contract), $this->laravel->bound($contract) ? 'OK' : ($required ? 'MISSING' : 'SKIPPED'));
        }
        if ($this->laravel->getProvider(ApprovalHostIntegrationServiceProvider::class) !== null) {
            foreach ([ApprovalPermissionAuthorizer::class, ApprovalHttpWorkspaceResolver::class] as $contract) {
                if ($contract === ApprovalHttpWorkspaceResolver::class && (! $http || config('approval.workspace.mode', 'legacy') !== 'legacy')) {
                    continue;
                }
                $this->add('host-kit:'.class_basename($contract), $this->laravel->bound($contract) ? 'OK' : 'WARNING',
                    'Required by the corresponding host-kit adapter, unless that adapter is replaced.');
            }
        }
        if ($this->workerEnabled('business_execute')) {
            $this->add('handlers:business', 'INFO', 'Verify registered approval.business.handlers for every executable workflow.');
        }
        if ($this->workerEnabled('timeouts_deliver')) {
            $this->add('handlers:escalation', 'INFO', 'Verify registered approval.timeout.escalation handlers for configured escalation keys.');
        }
    }

    private function checkSchema(): void
    {
        // Baseline schema, including operational columns that older migrations may lack.
        $tables = [
            'approval_workflows' => ['workflow_key', 'version_id', 'content_hash', 'definition'],
            'approvals' => ['request_id', 'status', 'workflow_hash', 'storage_version', 'domain_revision'],
            'approval_stages' => ['approval_id', 'stage_key', 'status', 'expiry_at'],
            'approval_votes' => ['approval_id', 'principal_id', 'actor_id'],
            'approval_assignments' => ['approval_id', 'stage_key', 'position_actors'],
            'approval_managed_assignments' => ['workflow_key', 'stage_key', 'revision', 'actors'],
            'approval_audits' => ['approval_id'],
            'approval_outbox' => ['aggregate_id', 'event_type', 'published_at', 'failed_at', 'available_at', 'locked_until', 'lock_token', 'attempts', 'delivery_outcome'],
            'approval_commands' => ['command_key'],
            'approval_grants' => ['principal_id'],
            'approval_veto_reviews' => ['approval_id'],
            'approval_timeout_actions' => ['approval_id', 'status', 'due_at'],
            'approval_exception_reviews' => ['approval_id'],
            'approval_assignment_slots' => ['approval_id', 'principal_id'],
            'approval_workflow_drafts' => [],
            'approval_workflow_heads' => [],
            'approval_workflow_admin_events' => [],
            'approval_delegation_locks' => [],
            'approval_grant_events' => [],
            'approval_business_executions' => ['outbox_message_id', 'status', 'available_at', 'locked_until', 'lock_token', 'attempts', 'failed_at'],
            'approval_outbox_redrives' => [],
        ];
        try {
            $connection = DB::connection(config('approval.persistence_connection'));
            $schema = $connection->getSchemaBuilder();
            foreach ($tables as $table => $columns) {
                if (! $schema->hasTable($table)) {
                    $this->add('table:'.$table, 'MISSING');

                    continue;
                }
                $missing = array_diff(['id', 'uuid', 'workspace_id', ...$columns], $schema->getColumnListing($table));
                $this->add('table:'.$table, $missing === [] ? 'OK' : 'ERROR', $missing === [] ? null : 'Missing columns: '.implode(', ', $missing));
            }
            if ($connection->getDriverName() === 'mysql') {
                $this->add('database:identifier_collation', 'INFO', 'Verify case-sensitive, accent-sensitive, non-padding identifier column collations.');
            }
            if ($connection->getDriverName() === 'sqlite' && $this->laravel->environment('production')) {
                $this->add('database:driver', 'WARNING', 'Validate production locking and concurrent workers on your chosen database.');
            }
        } catch (Throwable) {
            $this->add('database', 'ERROR', 'Schema inspection failed. Check the configured connection and database permissions.');
        }
    }

    private function checkListeners(): void
    {
        foreach ([
            'events.laravel_bridge_enabled' => ApprovalLifecyclePublished::class,
            'events.laravel_reminders_enabled' => ApprovalReminderDue::class,
        ] as $flag => $event) {
            if (config('approval.'.$flag, false)) {
                $this->add('listener:'.class_basename($event), $this->laravel['events']->hasListeners($event) ? 'OK' : 'MISSING', 'Disable this bridge flag if using a custom transport instead.');
            }
        }
        if (config('approval.events.laravel_bridge_enabled', false)) {
            foreach ([ApprovalActionRequired::class, ApprovalExceptionReviewRequired::class, ApprovalVetoReviewRequired::class] as $event) {
                $this->add('listener:'.class_basename($event), $this->laravel['events']->hasListeners($event) ? 'OK' : 'INFO', 'Optional actionable listener; the host may handle notifications through its lifecycle listener.');
            }
        }
    }

    private function workerEnabled(string $worker): bool
    {
        return (bool) $this->option('workers') || (bool) (config('approval.scheduler.enabled', false) && config('approval.scheduler.'.$worker, true));
    }

    private function checkSchedules(): void
    {
        $enabled = (bool) config('approval.scheduler.enabled', false);
        $this->add('package_schedules', $enabled ? 'ENABLED' : 'DISABLED', $enabled ? 'An external schedule:run or schedule:work process is still required.' : 'Verify manual scheduling if asynchronous processing is needed.');
        $this->add('laravel_event_bridge', config('approval.events.laravel_bridge_enabled', false) ? 'ENABLED' : 'DISABLED');
        if (! $enabled) {
            return;
        }
        try {
            $events = $this->laravel->make(Schedule::class)->events();
            foreach ([
                'timeouts_process' => 'approval:timeouts:process',
                'timeouts_deliver' => 'approval:timeouts:deliver',
                'business_execute' => 'approval:business:execute',
                'outbox_dispatch' => 'approval:outbox:dispatch',
            ] as $key => $command) {
                $matches = array_filter($events, static fn ($event): bool => is_string($event->command) && preg_match('/(?:^|\s)'.preg_quote($command, '/').'(?:\s|$)/', $event->command) === 1);
                $count = count($matches);
                $expected = (bool) config('approval.scheduler.'.$key, true);
                $this->add('schedule:'.$command, $count > 1 ? 'WARNING' : ($expected && $count === 0 ? 'MISSING' : ($count === 1 ? 'OK' : 'SKIPPED')),
                    'Matching command schedules: '.$count.'. Check for duplicate host definitions.');
            }
        } catch (Throwable) {
            $this->add('scheduler', 'ERROR', 'Could not inspect registered schedules.');
        }
        if (in_array(config('cache.default'), ['array', 'file', 'null'], true)) {
            $this->add('scheduler:cache', 'WARNING', 'Use shared cache locks for multiple scheduler instances.');
        }
        $this->add('scheduler:lease_budget', 'INFO', 'All claims in a batch start their leases together. Keep the complete batch duration below the lease, or reduce the batch limit.');
    }

    private function add(string $check, string $status, ?string $detail = null): void
    {
        $this->checks[] = $detail === null ? ['check' => $check, 'status' => $status] : ['check' => $check, 'status' => $status, 'detail' => $detail];
    }
}
