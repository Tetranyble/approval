<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Commands\CancelApproval;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Configuration\ApprovalRequestReconstitutor;
use Tetranyble\Approval\Application\Configuration\GovernanceRequirements;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\Services\ApprovalApplicationService;
use Tetranyble\Approval\Application\Services\ApprovalEventPersister;
use Tetranyble\Approval\Application\Services\ApprovalStageEvaluator;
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
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;
use Tetranyble\Approval\Tests\TestCase;

/**
 * These tests use real Laravel database transactions and Eloquent adapters.
 * Business-fact and access providers are deterministic fixture implementations,
 * because the host Loan/HR/Procurement module is not part of this package.
 */
class ApprovalApplicationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalApplicationService $service;

    private ApplicationTestClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new ApplicationTestClock(new DateTimeImmutable('2026-12-12T12:00:00Z'));
        $this->publish($this->workflow());

        $runtime = new ApplicationTestRuntimeProvider;
        $access = new ApplicationTestAccessGuard;
        $id = new ApplicationTestIdGenerator;
        $assigner = new AssignmentEngine([
            new UserResolver,
            new RoleResolver,
            new GroupResolver,
            new HierarchyResolver,
            new DynamicResolver([]),
        ]);
        $this->service = new ApprovalApplicationService(
            new LaravelApprovalTransactionManager,
            new EloquentApprovalRequestRepository,
            new EloquentPublishedWorkflowRepository,
            new EloquentApprovalAssignmentRepository,
            new EloquentDelegationAuthorityRepository,
            new EloquentApprovalCommandReceiptRepository,
            new WorkflowCompiler(new GovernanceRequirements),
            new ApprovalRequestReconstitutor,
            $assigner,
            new ApprovalStageEvaluator(new RejectionEngine, new AuthorizationEvaluator),
            new ApprovalEventPersister(new EloquentApprovalAuditJournal, new EloquentApprovalOutbox),
            $runtime,
            $access,
            $this->clock,
            $id,
            new ApprovalTimeoutRegistrar(
                new EloquentApprovalTimeoutActionRepository
            ),
        );
    }

    private function workflow(): array
    {
        $stage = static fn (string $key, array $deps, string $principal, array $timeout = []): array => [
            'key' => $key,
            'depends_on' => $deps,
            'authorization' => ['mode' => 'MANUAL'],
            'decision' => ['type' => 'ANY_ONE'],
            'assignment' => ['strategy' => 'USER', 'user_ids' => [$principal]],
            'coordination' => 'SEQUENTIAL',
            'rejection' => [['type' => 'ANY_REJECT']],
            'timeout' => $timeout,
            'delegation' => 'DISABLED',
            'sod' => [['type' => 'NO_SELF_APPROVAL']],
        ];

        return [
            'workspace_id' => 'workspace-1', 'workflow_key' => 'LOAN', 'version_id' => 'v1',
            'stages' => [
                $stage('MANAGER', [], 'alice', [
                    ['id' => 'expire_1h', 'type' => 'EXPIRE', 'after_seconds' => 3600],
                ]),
                $stage('COMMITTEE', [['stage' => 'MANAGER']], 'bob'),
            ],
        ];
    }

    private function publish(array $config): void
    {
        $definition = WorkflowDefinition::fromArray($config);
        $workflowId = DB::table('approval_workflows')->insertGetId([
            'uuid' => (string) str()->ulid(),
            'workspace_id' => $definition->workspaceId,
            'workflow_key' => $definition->workflowKey,
            'version_id' => $definition->versionId,
            'definition' => json_encode($config, JSON_THROW_ON_ERROR),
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

    }

    private function submit(string $key = 'submit-1', string $subject = 'loan-100'): ApprovalOperationResult
    {
        return $this->service->submit(new SubmitApproval(
            'workspace-1', 'LOAN', 'loan', $subject, 'requester', $key
        ));
    }

    public function test_submission_persists_assignments_events_and_receipt_atomically(): void
    {
        $result = $this->submit();
        $this->assertSame(ApprovalRequestStatus::IN_PROGRESS, $result->status);
        $this->assertDatabaseHas('approvals', ['workspace_id' => 'workspace-1', 'request_id' => $result->requestId]);
        $this->assertDatabaseHas('approval_stages', ['stage_key' => 'MANAGER', 'status' => 'ACTIVE']);
        $this->assertSame(1, DB::table('approval_assignments')->count());
        $this->assertSame(2, DB::table('approval_audits')->count());
        $this->assertSame(2, DB::table('approval_outbox')->count());
        $this->assertSame(1, DB::table('approval_commands')->count());
    }

    public function test_submission_replay_does_not_write_anything_twice(): void
    {
        $first = $this->submit();
        $second = $this->submit();
        $this->assertTrue($second->replayed);
        $this->assertSame($first->requestId, $second->requestId);
        $this->assertSame(1, DB::table('approvals')->count());
        $this->assertSame(2, DB::table('approval_audits')->count());
    }

    public function test_two_human_decisions_advance_and_authorize(): void
    {
        $submitted = $this->submit();
        $first = $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $submitted->requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'vote-1'
        ));
        $this->assertTrue($first->decisionRecorded);
        $this->assertSame(ApprovalRequestStatus::IN_PROGRESS, $first->status);
        $this->assertDatabaseHas('approval_stages', ['stage_key' => 'COMMITTEE', 'status' => 'ACTIVE']);
        $this->assertSame(2, DB::table('approval_assignments')->count());

        $second = $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $submitted->requestId, 'COMMITTEE', 'bob', 'bob', Vote::APPROVE, 'vote-2'
        ));
        $this->assertSame(ApprovalRequestStatus::AUTHORIZED, $second->status);
        $this->assertSame(2, DB::table('approval_votes')->count());
        $this->assertSame(DB::table('approvals')->value('domain_revision'), DB::table('approval_audits')->max('event_sequence'));
        $this->assertSame(DB::table('approval_audits')->count(), DB::table('approval_outbox')->count());
    }

    public function test_unauthorized_actor_cannot_probe_existing_command_keys(): void
    {
        $submitted = $this->submit('private-command');
        foreach (['private-command', 'unused-command'] as $key) {
            try {
                $this->service->castDecision(new CastApprovalDecision(
                    'workspace-1', $submitted->requestId, 'MANAGER', 'intruder', 'intruder', Vote::APPROVE, $key
                ));
                $this->fail('Expected vote permission denial');
            } catch (DomainException $exception) {
                self::assertSame('Vote permission denied', $exception->getMessage());
            }
        }
        self::assertSame(1, DB::table('approval_commands')->count());
        self::assertSame(0, DB::table('approval_votes')->count());
    }

    public function test_submission_receipt_cannot_redirect_to_another_subject(): void
    {
        $this->submit('submit-first', 'loan-first');
        $second = $this->submit('submit-second', 'loan-second');
        DB::table('approval_commands')->where('command_key', 'submit-first')
            ->update(['result_request_id' => $second->requestId]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Command receipt references a different submission');
        $this->submit('submit-first', 'loan-first');
    }

    public function test_authorized_vote_replays_after_stage_advances(): void
    {
        $submitted = $this->submit();
        $command = new CastApprovalDecision(
            'workspace-1', $submitted->requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'vote-replay'
        );
        self::assertTrue($this->service->castDecision($command)->decisionRecorded);
        $replay = $this->service->castDecision($command);
        self::assertTrue($replay->replayed);
        self::assertSame($submitted->requestId, $replay->requestId);
        self::assertSame(1, DB::table('approval_votes')->count());
    }

    public function test_receipt_cannot_redirect_replay_to_another_approval(): void
    {
        $first = $this->submit('submit-first', 'loan-first');
        $second = $this->submit('submit-second', 'loan-second');
        $command = new CastApprovalDecision(
            'workspace-1', $first->requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'vote-replay'
        );
        $this->service->castDecision($command);
        DB::table('approval_commands')->where('command_key', 'vote-replay')
            ->update(['result_request_id' => $second->requestId]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Command receipt references a different approval');
        $this->service->castDecision($command);
    }

    public function test_expired_vote_attempt_commits_expiry_without_recording_vote(): void
    {
        $submitted = $this->submit();
        $this->clock->current = $this->clock->current->modify('+1 hour');
        $result = $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $submitted->requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'late-vote'
        ));
        $this->assertSame(ApprovalRequestStatus::EXPIRED, $result->status);
        $this->assertFalse($result->decisionRecorded);
        $this->assertSame(0, DB::table('approval_votes')->count());
        $this->assertDatabaseHas('approval_stages', ['stage_key' => 'MANAGER', 'status' => 'EXPIRED']);
    }

    public function test_conflicting_idempotency_key_fails_closed(): void
    {
        $this->submit('same-key', 'loan-100');
        $this->expectException(DomainException::class);
        $this->submit('same-key', 'loan-200');
    }

    public function test_unassigned_person_cannot_vote_and_no_receipt_is_written(): void
    {
        $submitted = $this->submit();
        try {
            $this->service->castDecision(new CastApprovalDecision(
                'workspace-1', $submitted->requestId, 'MANAGER', 'bob', 'bob', Vote::APPROVE, 'unauthorized'
            ));
            $this->fail('Expected an authorization failure');
        } catch (DomainException) {
            $this->assertSame(0, DB::table('approval_votes')->count());
            $this->assertSame(1, DB::table('approval_commands')->count());
        }
    }

    public function test_veto_stage_activates_with_unresolved_clearance(): void
    {
        $config = $this->workflow();
        $config['version_id'] = 'v2';
        $config['stages'][0]['rejection'] = [
            ['type' => 'QUORUM_IMPOSSIBLE'],
            ['type' => 'VETO', 'reviewer_ids' => ['compliance']],
        ];
        $this->publish($config);
        $submitted = $this->submit('veto-submit');
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $submitted->status);
        $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $submitted->requestId, 'MANAGER', 'alice', 'alice', Vote::APPROVE, 'veto-vote'
        ));
        $this->assertDatabaseHas('approval_stages', [
            'stage_key' => 'MANAGER', 'status' => 'ACTIVE',
        ]);
    }

    public function test_cancel_after_deadline_commits_expiration_instead(): void
    {
        $submitted = $this->submit();
        $this->clock->current = $this->clock->current->modify('+2 hours');
        $result = $this->service->cancel(new CancelApproval(
            'workspace-1', $submitted->requestId, 'requester', 'REQUESTER_WITHDRAWN', 'cancel-after-expiry'
        ));
        $this->assertSame(ApprovalRequestStatus::EXPIRED, $result->status);
        $this->assertDatabaseHas('approvals', [
            'request_id' => $submitted->requestId, 'status' => 'EXPIRED',
        ]);
    }

    public function test_cancellation_is_durable_and_terminal(): void
    {
        $submitted = $this->submit();
        $cancelled = $this->service->cancel(new CancelApproval(
            'workspace-1', $submitted->requestId, 'requester', 'REQUESTER_WITHDRAWN', 'cancel-1'
        ));
        $this->assertSame(ApprovalRequestStatus::CANCELLED, $cancelled->status);
        $this->assertDatabaseHas('approvals', ['request_id' => $submitted->requestId, 'status' => 'CANCELLED']);
        $this->assertSame(DB::table('approvals')->value('domain_revision'), DB::table('approval_audits')->max('event_sequence'));
    }
}
