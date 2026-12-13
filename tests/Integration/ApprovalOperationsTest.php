<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalBusinessExecution;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalTimeoutAction;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(ApprovalAccessGuard::class, ApplicationTestAccessGuard::class);
        $this->app->bind(ApprovalRuntimeProvider::class, ApplicationTestRuntimeProvider::class);
        $this->app->instance(ApprovalClock::class, new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')));
    }

    public function test_diagnose_checks_every_table_without_requiring_disabled_worker_bindings(): void
    {
        config(['approval.http.enabled' => false, 'approval.scheduler.enabled' => false, 'approval.events.laravel_bridge_enabled' => false, 'approval.events.laravel_reminders_enabled' => false]);
        self::assertSame(0, Artisan::call('approval:diagnose', ['--json' => true]));
        $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->keyBy('check');
        self::assertCount(21, $checks->filter(static fn (array $check): bool => str_starts_with($check['check'], 'table:')));
        self::assertSame('OK', $checks['table:approval_outbox_redrives']['status']);
        self::assertSame('SKIPPED', $checks['binding:ApprovalEventPublisher']['status']);
        self::assertSame('SKIPPED', $checks['binding:TimeoutReminderSender']['status']);
    }

    public function test_manual_worker_profile_and_invalid_settings_fail_diagnostics(): void
    {
        config(['approval.scheduler.enabled' => false, 'approval.business_execution_lease_seconds' => 3601]);
        self::assertSame(1, Artisan::call('approval:diagnose', ['--json' => true, '--workers' => true]));
        $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->keyBy('check');
        self::assertSame('ERROR', $checks['config:business_execution_lease_seconds']['status']);
        self::assertSame('MISSING', $checks['binding:ApprovalEventPublisher']['status']);
        self::assertSame('MISSING', $checks['binding:TimeoutReminderSender']['status']);
    }

    public function test_diagnose_reports_missing_http_guards_and_bridge_listeners(): void
    {
        config(['approval.http.enabled' => true, 'approval.http.workflow_administration_enabled' => true, 'approval.events.laravel_bridge_enabled' => true]);
        self::assertSame(1, Artisan::call('approval:diagnose', ['--json' => true]));
        $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->keyBy('check');
        self::assertSame('MISSING', $checks['binding:ApprovalHttpPrincipalResolver']['status']);
        self::assertSame('MISSING', $checks['binding:WorkflowAdministrationGuard']['status']);
        self::assertSame('MISSING', $checks['listener:ApprovalLifecyclePublished']['status']);
    }

    public function test_strict_diagnostics_fail_on_warning(): void
    {
        config(['approval.http.enabled' => false, 'approval.http.workflow_administration_enabled' => true]);
        self::assertSame(0, Artisan::call('approval:diagnose'));
        self::assertSame(1, Artisan::call('approval:diagnose', ['--strict' => true]));
    }

    public function test_diagnose_identifies_duplicate_schedules(): void
    {
        config(['approval.scheduler.enabled' => true, 'approval.scheduler.timeouts_process' => true,
            'approval.scheduler.timeouts_deliver' => false, 'approval.scheduler.business_execute' => false,
            'approval.scheduler.outbox_dispatch' => false]);
        $schedule = $this->app->make(Schedule::class);
        $schedule->command('approval:timeouts:process --limit=10')->everyMinute();
        $schedule->command('approval:timeouts:process --limit=20')->everyMinute();
        Artisan::call('approval:diagnose', ['--json' => true]);
        $checks = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->keyBy('check');
        self::assertSame('WARNING', $checks['schedule:approval:timeouts:process']['status']);
    }

    public function test_diagnose_does_not_disclose_connection_exception_details(): void
    {
        config(['approval.persistence_connection' => 'private-connection-secret']);
        self::assertSame(1, Artisan::call('approval:diagnose', ['--json' => true]));
        $output = Artisan::output();
        $checks = collect(json_decode($output, true, flags: JSON_THROW_ON_ERROR))->keyBy('check');
        self::assertSame('ERROR', $checks['database']['status']);
        self::assertStringNotContainsString('private-connection-secret', $output);
    }

    public function test_status_reports_deadlines_and_delivery_health_with_workspace_scope(): void
    {
        $past = '2026-12-13 11:00:00';
        $future = '2026-12-13 13:00:00';
        $request = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        $other = Approval::factory()->create(['workspace_id' => 'workspace-b']);
        $stage = ApprovalStage::factory()->forApproval($request)->create(['expiry_at' => $past]);
        ApprovalStage::factory()->forApproval($other)->create(['expiry_at' => $past]);
        ApprovalTimeoutAction::factory()->forStage($stage)->create(['due_at' => $past]);
        ApprovalOutboxMessage::factory()->forApproval($request)->create(['available_at' => $past, 'locked_until' => $past]);
        ApprovalOutboxMessage::factory()->forApproval($request)->create(['available_at' => $future]);
        ApprovalOutboxMessage::factory()->forApproval($request)->create(['event_type' => 'APPROVAL_TIMEOUT_REMIND', 'failed_at' => $past, 'last_error' => 'secret error']);
        ApprovalOutboxMessage::factory()->forApproval($other)->create(['failed_at' => $past]);
        $authorized = Approval::factory()->authorized()->create(['workspace_id' => 'workspace-a']);
        $event = ApprovalOutboxMessage::factory()->forApproval($authorized)->create(['event_type' => 'REQUEST_AUTHORIZED']);
        ApprovalBusinessExecution::factory()->forAuthorizedApproval($authorized, $event)->create(['status' => 'DEAD', 'failed_at' => $past]);
        $unprojected = Approval::factory()->authorized()->create(['workspace_id' => 'workspace-a']);
        ApprovalOutboxMessage::factory()->forApproval($unprojected)->create(['event_type' => 'REQUEST_AUTHORIZED']);

        self::assertSame(1, Artisan::call('approval:status', ['--workspace' => 'workspace-a', '--json' => true, '--fail-on-dead' => true]));
        $output = Artisan::output();
        $counts = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $counts['approvals_in_progress']);
        self::assertSame(1, $counts['overdue_active_stages']);
        self::assertSame(1, $counts['timeout_actions_due']);
        self::assertSame(1, $counts['general_outbox_expired_leases']);
        self::assertSame(0, $counts['general_outbox_dead']);
        self::assertSame(1, $counts['timeout_delivery_dead']);
        self::assertSame(1, $counts['business_dead']);
        self::assertSame(1, $counts['business_unprojected']);
        self::assertStringNotContainsString('secret error', $output);
        self::assertStringNotContainsString($request->request_id, $output);
    }

    public function test_status_rejects_invalid_workspace(): void
    {
        self::assertSame(2, Artisan::call('approval:status', ['--workspace' => str_repeat('a', 192)]));
    }
}
