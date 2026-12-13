<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\DTO\ApprovedBusinessAction;
use Tetranyble\Approval\Application\Port\Out\ApprovedBusinessActionHandler;
use Tetranyble\Approval\Application\Services\ApprovalBusinessExecutionWorker;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentBusinessExecutionRepository;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalBusinessExecutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_event_is_projected_executed_and_not_executed_twice(): void
    {
        $request = Approval::factory()->authorized()->create(['workspace_id' => 'workspace-1']);
        ApprovalOutboxMessage::factory()->forApproval($request)->create([
            'event_type' => 'REQUEST_AUTHORIZED', 'payload' => ['request_id' => $request->request_id, 'sequence' => 2],
        ]);
        $handled = new class implements ApprovedBusinessActionHandler
        {
            public array $calls = [];

            public function workflowKey(): string
            {
                return 'LOAN';
            }

            public function execute(ApprovedBusinessAction $action): void
            {
                $this->calls[] = $action;
            }
        };
        $worker = new ApprovalBusinessExecutionWorker(
            new EloquentBusinessExecutionRepository,
            new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')),
            [$handled],
        );
        $first = $worker->process();
        self::assertSame(1, $first['projected']);
        self::assertSame(1, $first['succeeded']);
        self::assertCount(1, $handled->calls);
        self::assertSame('workspace-1', $handled->calls[0]->workspaceId);
        self::assertSame($request->subject_id, $handled->calls[0]->subjectId);
        self::assertSame(0, $worker->process()['succeeded']);
        self::assertSame('SUCCEEDED', (new EloquentBusinessExecutionRepository)->status('workspace-1', $request->request_id)->state);
        self::assertNull((new EloquentBusinessExecutionRepository)->status('workspace-2', $request->request_id));
        self::assertSame(1, DB::table('approval_business_executions')->count());
    }

    public function test_failed_execution_retries_and_authorization_is_not_modified(): void
    {
        $request = Approval::factory()->authorized()->create(['workspace_id' => 'workspace-1']);
        ApprovalOutboxMessage::factory()->forApproval($request)->create(['event_type' => 'REQUEST_AUTHORIZED']);
        $handler = new class implements ApprovedBusinessActionHandler
        {
            public int $calls = 0;

            public function workflowKey(): string
            {
                return 'LOAN';
            }

            public function execute(ApprovedBusinessAction $action): void
            {
                $this->calls++;
                throw new \RuntimeException('Temporary downstream outage');
            }
        };
        $worker = new ApprovalBusinessExecutionWorker(
            new EloquentBusinessExecutionRepository,
            new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')),
            [$handler], maxAttempts: 1,
        );
        $result = $worker->process();
        self::assertSame(1, $result['dead']);
        self::assertSame('DEAD', (new EloquentBusinessExecutionRepository)->status('workspace-1', $request->request_id)->state);
        self::assertSame('AUTHORIZED', $request->fresh()->status);
        self::assertSame(0, $worker->process()['succeeded']);
    }

    public function test_non_authorized_events_do_not_execute(): void
    {
        $request = Approval::factory()->create(['workspace_id' => 'workspace-1']);
        ApprovalOutboxMessage::factory()->forApproval($request)->create(['event_type' => 'REQUEST_SUBMITTED']);
        $repository = new EloquentBusinessExecutionRepository;
        self::assertSame(0, $repository->project(50, new DateTimeImmutable('2026-12-13T12:00:00Z')));
        self::assertSame(0, DB::table('approval_business_executions')->count());
    }
}
