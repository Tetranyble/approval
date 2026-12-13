<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Configuration\ApprovalRequestReconstitutor;
use Tetranyble\Approval\Application\Configuration\GovernanceRequirements;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\DTO\TimeoutDelivery;
use Tetranyble\Approval\Application\Port\Out\TimeoutEscalationHandler;
use Tetranyble\Approval\Application\Port\Out\TimeoutReminderSender;
use Tetranyble\Approval\Application\Services\ApprovalApplicationService;
use Tetranyble\Approval\Application\Services\ApprovalEventPersister;
use Tetranyble\Approval\Application\Services\ApprovalStageEvaluator;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutDeliveryWorker;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutProcessor;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutRegistrar;
use Tetranyble\Approval\Domain\Assignment\AssignmentEngine;
use Tetranyble\Approval\Domain\Assignment\Resolvers\DynamicResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\GroupResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\HierarchyResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\RoleResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\UserResolver;
use Tetranyble\Approval\Domain\Authorization\AuthorizationEvaluator;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Rejection\RejectionEngine;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAssignmentRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAuditJournal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalCommandReceiptRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalOutbox;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalRequestRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalTimeoutActionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAuthorityRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentPublishedWorkflowRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentTimeoutDeliveryOutbox;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;
use Tetranyble\Approval\Tests\TestCase;

/** Uses real DB tables. No repository mocks. Only host notification adapters are fakes. */
class ApprovalTimeoutExecutionTest extends TestCase
{
    use RefreshDatabase;

    private ApplicationTestClock $clock;

    private ApprovalApplicationService $service;

    private ApprovalTimeoutProcessor $processor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new ApplicationTestClock(new DateTimeImmutable('2026-12-12T12:00:00Z'));
        $workflow = [
            'workspace_id' => 'workspace-1', 'workflow_key' => 'TIMEOUT', 'version_id' => 'v1',
            'stages' => [[
                'key' => 'MANAGER', 'depends_on' => [],
                'authorization' => ['mode' => 'MANUAL'],
                'decision' => ['type' => 'ANY_ONE'],
                'assignment' => ['strategy' => 'USER', 'user_ids' => ['alice']],
                'coordination' => 'SEQUENTIAL',
                'rejection' => [['type' => 'ANY_REJECT']],
                'timeout' => [
                    ['id' => 'remind_12h', 'type' => 'REMIND', 'after_seconds' => 43200],
                    ['id' => 'escalate_24h', 'type' => 'ESCALATE', 'after_seconds' => 86400, 'handler_key' => 'NOTIFY_SUPERVISOR'],
                    ['id' => 'expire_72h', 'type' => 'EXPIRE', 'after_seconds' => 259200],
                ],
                'delegation' => 'DISABLED', 'sod' => [['type' => 'NO_SELF_APPROVAL']],
            ]],
        ];
        $definition = WorkflowDefinition::fromArray($workflow);
        $workflowId = DB::table('approval_workflows')->insertGetId([
            'uuid' => (string) str()->ulid(),
            'workspace_id' => $definition->workspaceId, 'workflow_key' => $definition->workflowKey,
            'version_id' => $definition->versionId,
            'definition' => json_encode($workflow, JSON_THROW_ON_ERROR),
            'content_hash' => $definition->contentHash,
            'published_at' => '2026-12-12 10:00:00.000000',
        ]);
        DB::table('approval_workflow_heads')->insertOrIgnore([
            'uuid' => (string) str()->ulid(),
            'workspace_id' => $definition->workspaceId,
            'workflow_key' => $definition->workflowKey,
            'active_workflow_id' => null,
            'updated_at' => '2026-12-13 10:00:00.000000',
        ]);
        DB::table('approval_workflow_heads')
            ->where('workspace_id', $definition->workspaceId)
            ->where('workflow_key', $definition->workflowKey)
            ->update(['active_workflow_id' => $workflowId]);

        $transactions = new LaravelApprovalTransactionManager;
        $requests = new EloquentApprovalRequestRepository;
        $workflows = new EloquentPublishedWorkflowRepository;
        $actions = new EloquentApprovalTimeoutActionRepository;
        $compiler = new WorkflowCompiler(
            new GovernanceRequirements,
            registeredEscalationHandlers: ['NOTIFY_SUPERVISOR']
        );
        $restore = new ApprovalRequestReconstitutor;
        $registrar = new ApprovalTimeoutRegistrar($actions);
        $events = new ApprovalEventPersister(new EloquentApprovalAuditJournal, new EloquentApprovalOutbox);
        $this->service = new ApprovalApplicationService(
            $transactions, $requests, $workflows,
            new EloquentApprovalAssignmentRepository, new EloquentDelegationAuthorityRepository,
            new EloquentApprovalCommandReceiptRepository, $compiler, $restore,
            new AssignmentEngine([new UserResolver, new RoleResolver, new GroupResolver,
                new HierarchyResolver, new DynamicResolver([])]),
            new ApprovalStageEvaluator(new RejectionEngine, new AuthorizationEvaluator),
            $events, new ApplicationTestRuntimeProvider, new ApplicationTestAccessGuard,
            $this->clock, new ApplicationTestIdGenerator, $registrar,
        );
        $this->processor = new ApprovalTimeoutProcessor(
            $transactions, $requests, $workflows, $compiler, $restore, $actions, $registrar,
            new EloquentApprovalOutbox, $events, $this->clock,
        );
    }

    private function submit(): string
    {
        return $this->service->submit(new SubmitApproval(
            'workspace-1', 'TIMEOUT', 'loan', 'loan-42', 'requester', 'submit-1'
        ))->requestId;
    }

    private function move(string $relative): void
    {
        $this->clock->current = (new DateTimeImmutable('2026-12-12T12:00:00Z'))->modify($relative);
    }

    public function test_activation_atomically_schedules_three_actions(): void
    {
        $requestId = $this->submit();
        $this->assertSame(3, DB::table('approval_timeout_actions')->count());
        $this->assertSame(3, DB::table('approval_timeout_actions')->where('status', 'PENDING')->count());
        $this->assertDatabaseHas('approval_timeout_actions', [
            'workspace_id' => 'workspace-1', 'stage_key' => 'MANAGER', 'action_id' => 'remind_12h',
            'due_at' => '2026-12-13 00:00:00.000000',
        ]);
        $this->assertSame(2, DB::table('approval_outbox')->count());
    }

    public function test_reminder_and_escalation_enqueued_once(): void
    {
        $this->submit();
        $this->move('+13 hours');
        $first = $this->processor->processDue();
        $this->assertSame(1, $first['enqueued']);
        $this->assertDatabaseHas('approval_timeout_actions', ['action_id' => 'remind_12h', 'status' => 'ENQUEUED']);
        $this->assertDatabaseHas('approval_outbox', ['event_type' => 'APPROVAL_TIMEOUT_REMIND']);
        $this->assertSame(0, $this->processor->processDue()['enqueued']);
        $this->move('+25 hours');
        $second = $this->processor->processDue();
        $this->assertSame(1, $second['enqueued']);
        $this->assertDatabaseHas('approval_timeout_actions', ['action_id' => 'escalate_24h', 'status' => 'ENQUEUED']);
        $this->assertSame(1, DB::table('approval_outbox')->where('event_type', 'APPROVAL_TIMEOUT_ESCALATE')->count());
    }

    public function test_late_scan_expires_without_retroactive_notifications(): void
    {
        $this->submit();
        $this->move('+73 hours');
        $result = $this->processor->processDue();
        $this->assertSame(1, $result['expired']);
        $this->assertSame(0, $result['enqueued']);
        $this->assertDatabaseHas('approvals', ['status' => 'EXPIRED']);
        $this->assertDatabaseHas('approval_timeout_actions', ['action_id' => 'expire_72h', 'status' => 'EXECUTED']);
        $this->assertDatabaseHas('approval_timeout_actions', ['action_id' => 'remind_12h', 'status' => 'CANCELLED']);
        $this->assertSame(0, DB::table('approval_outbox')->where('event_type', 'APPROVAL_TIMEOUT_REMIND')->count());
        $this->assertSame(0, $this->processor->processDue()['expired']);
    }

    public function test_early_approval_cancels_future_actions(): void
    {
        $requestId = $this->submit();
        $result = $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'vote-1'
        ));
        $this->assertSame(ApprovalRequestStatus::AUTHORIZED, $result->status);
        $this->assertSame(3, DB::table('approval_timeout_actions')->where('status', 'CANCELLED')->count());
        $this->move('+80 hours');
        $this->assertSame(0, $this->processor->processDue()['expired']);
    }

    public function test_late_vote_path_marks_expiry_executed(): void
    {
        $requestId = $this->submit();
        $this->move('+72 hours');
        $result = $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'late-vote'
        ));
        $this->assertSame(ApprovalRequestStatus::EXPIRED, $result->status);
        $this->assertDatabaseHas('approval_timeout_actions', [
            'action_id' => 'expire_72h', 'status' => 'EXECUTED',
        ]);
        $this->assertDatabaseHas('approval_timeout_actions', [
            'action_id' => 'remind_12h', 'status' => 'CANCELLED',
        ]);
    }

    public function test_delivery_is_idempotent_and_escalation_uses_registered_handler(): void
    {
        $this->submit();
        $this->move('+25 hours');
        $this->processor->processDue();
        $sender = new class implements TimeoutReminderSender
        {
            public array $keys = [];

            public function send(TimeoutDelivery $delivery): void
            {
                $this->keys[] = $delivery->idempotencyKey;
            }
        };
        $handler = new class implements TimeoutEscalationHandler
        {
            public array $keys = [];

            public function key(): string
            {
                return 'NOTIFY_SUPERVISOR';
            }

            public function handle(TimeoutDelivery $delivery): void
            {
                $this->keys[] = $delivery->idempotencyKey;
            }
        };
        $worker = new ApprovalTimeoutDeliveryWorker(new EloquentTimeoutDeliveryOutbox, $this->clock, $sender, [$handler]);
        $result = $worker->deliver();
        $this->assertSame(2, $result['sent']);
        $this->assertCount(1, $sender->keys);
        $this->assertCount(1, $handler->keys);
        $this->assertSame(0, $worker->deliver()['sent']);
        $this->assertSame(2, DB::table('approval_outbox')->where('delivery_outcome', 'SENT')->count());
    }

    public function test_retries_do_not_lose_message(): void
    {
        $this->submit();
        $this->move('+13 hours');
        $this->processor->processDue();
        $sender = new class implements TimeoutReminderSender
        {
            public int $calls = 0;

            public function send(TimeoutDelivery $delivery): void
            {
                $this->calls++;
                if ($this->calls === 1) {
                    throw new \RuntimeException('Temporary provider failure');
                }
            }
        };
        $worker = new ApprovalTimeoutDeliveryWorker(new EloquentTimeoutDeliveryOutbox, $this->clock, $sender);
        $this->assertSame(1, $worker->deliver()['retried']);
        $this->assertSame(0, $worker->deliver()['sent']);
        $this->clock->current = $this->clock->current->modify('+61 seconds');
        $this->assertSame(1, $worker->deliver()['sent']);
        $this->assertSame(2, $sender->calls);
        $this->assertSame(2, DB::table('approval_outbox')->where('event_type', 'APPROVAL_TIMEOUT_REMIND')->value('attempts'));
    }

    public function test_delivery_skips_stage_that_closed_after_enqueue(): void
    {
        $requestId = $this->submit();
        $this->move('+13 hours');
        $this->processor->processDue();
        $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'vote-1'
        ));
        $sender = new class implements TimeoutReminderSender
        {
            public int $calls = 0;

            public function send(TimeoutDelivery $delivery): void
            {
                $this->calls++;
            }
        };
        $result = (new ApprovalTimeoutDeliveryWorker(new EloquentTimeoutDeliveryOutbox, $this->clock, $sender))->deliver();
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, $sender->calls);
    }
}
