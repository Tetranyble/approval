<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\TimeoutReminderSender;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalLifecyclePublished;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalReminderDue;
use Throwable;

/** Read-only operational checks. Does not resolve or invoke host integrations. */
class DiagnoseApprovalInstallation extends Command
{
    protected $signature = 'approval:diagnose {--json : Print machine-readable findings}';

    protected $description = 'Inspect approval schema, required host bindings, event bridge and scheduler settings';

    public function handle(): int
    {
        $container = $this->laravel;
        $checks = [];
        foreach ([
            ApprovalRuntimeProvider::class,
            ApprovalAccessGuard::class,
            ApprovalEventPublisher::class,
            TimeoutReminderSender::class,
        ] as $contract) {
            $checks[] = [
                'check' => 'binding:'.class_basename($contract),
                'status' => $container->bound($contract) ? 'OK' : 'MISSING',
            ];
        }

        try {
            $connection = DB::connection(config('approval.persistence_connection'));
            $schema = $connection->getSchemaBuilder();
            foreach (['approvals', 'approval_stages', 'approval_assignments',
                'approval_assignment_slots', 'approval_outbox', 'approval_timeout_actions'] as $table) {
                $checks[] = ['check' => 'table:'.$table, 'status' => $schema->hasTable($table) ? 'OK' : 'MISSING'];
            }
        } catch (Throwable $exception) {
            $checks[] = ['check' => 'database', 'status' => 'ERROR', 'detail' => $exception->getMessage()];
        }

        if ((bool) config('approval.events.laravel_bridge_enabled', false)) {
            $subscribed = $container['events']->hasListeners(
                ApprovalLifecyclePublished::class
            );
            $checks[] = [
                'check' => 'listener:ApprovalLifecyclePublished',
                'status' => $subscribed ? 'OK' : 'MISSING',
            ];
        }
        if ((bool) config('approval.events.laravel_reminders_enabled', false)) {
            $subscribed = $container['events']->hasListeners(
                ApprovalReminderDue::class
            );
            $checks[] = [
                'check' => 'listener:ApprovalReminderDue',
                'status' => $subscribed ? 'OK' : 'MISSING',
            ];
        }
        $checks[] = [
            'check' => 'package_schedules',
            'status' => (bool) config('approval.scheduler.enabled', false) ? 'ENABLED' : 'DISABLED',
        ];
        $checks[] = [
            'check' => 'laravel_event_bridge',
            'status' => (bool) config('approval.events.laravel_bridge_enabled', false) ? 'ENABLED' : 'DISABLED',
        ];
        if ($this->option('json')) {
            $this->line(json_encode($checks, JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Check', 'Status'], array_map(
                static fn (array $check): array => [$check['check'], $check['status']], $checks
            ));
        }
        $broken = array_filter($checks, static fn (array $check): bool => in_array($check['status'], ['MISSING', 'ERROR'], true)
        );

        return $broken === [] ? self::SUCCESS : self::FAILURE;
    }
}
