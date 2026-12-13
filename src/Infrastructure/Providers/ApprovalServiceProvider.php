<?php

namespace Tetranyble\Approval\Infrastructure\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Routes\ApprovalApiRoutes;
use Tetranyble\Approval\Infrastructure\Console\ApprovalOutboxStatus;
use Tetranyble\Approval\Infrastructure\Console\ApprovalStatus;
use Tetranyble\Approval\Infrastructure\Console\DeliverApprovalTimeouts;
use Tetranyble\Approval\Infrastructure\Console\DiagnoseApprovalInstallation;
use Tetranyble\Approval\Infrastructure\Console\DispatchApprovalOutbox;
use Tetranyble\Approval\Infrastructure\Console\ExecuteApprovedBusinessActions;
use Tetranyble\Approval\Infrastructure\Console\ProcessApprovalTimeouts;
use Tetranyble\Approval\Infrastructure\Console\RedriveApprovalOutbox;
use Tetranyble\Approval\Infrastructure\Console\SeedApprovalWorkflows;

class ApprovalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/approval.php', 'approval');
        $this->app->register(ApprovalPersistenceServiceProvider::class);
        $this->app->register(ApprovalApplicationServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');
        if ((bool) config('approval.http.enabled', false)) {
            ApprovalApiRoutes::register(
                (string) config('approval.http.prefix', 'api/approvals'),
                (array) config('approval.http.middleware', ['auth:api']),
            );
        }
        if ($this->app->runningInConsole()) {
            $this->commands([
                ProcessApprovalTimeouts::class,
                DeliverApprovalTimeouts::class,
                ExecuteApprovedBusinessActions::class,
                DispatchApprovalOutbox::class,
                ApprovalOutboxStatus::class,
                ApprovalStatus::class,
                RedriveApprovalOutbox::class,
                DiagnoseApprovalInstallation::class,
                SeedApprovalWorkflows::class,
            ]);
        }
        // Opt-in package schedules: choose package-managed OR manual host schedules, not both.
        if ((bool) config('approval.scheduler.enabled', false)) {
            $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
                $workers = [
                    'timeouts_process' => 'approval:timeouts:process',
                    'timeouts_deliver' => 'approval:timeouts:deliver',
                    'business_execute' => 'approval:business:execute',
                    'outbox_dispatch' => 'approval:outbox:dispatch',
                ];
                $limit = max(1, min(1000, (int) config('approval.scheduler.batch_limit', 100)));
                $overlap = max(1, min(1440, (int) config('approval.scheduler.overlap_minutes', 10)));
                foreach ($workers as $key => $command) {
                    if (! (bool) config('approval.scheduler.'.$key, true)) {
                        continue;
                    }
                    $schedule->command($command.' --limit='.$limit)
                        ->everyMinute()
                        ->withoutOverlapping($overlap);
                }
            });
        }
        $this->publishes([
            __DIR__.'/../../../config/approval.php' => config_path('approval.php'),
        ], 'approval-config');
        $this->publishesMigrations([
            __DIR__.'/../../../database/migrations' => database_path('migrations'),
        ], 'approval-migrations');
    }
}
