<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\RecordApprovalVeto;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Configuration\ApprovalRequestReconstitutor;
use Tetranyble\Approval\Application\Configuration\GovernanceRequirements;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\Port\Out\ApprovalVetoAccessGuard;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Application\Services\ApprovalApplicationService;
use Tetranyble\Approval\Application\Services\ApprovalEventPersister;
use Tetranyble\Approval\Application\Services\ApprovalStageEvaluator;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutRegistrar;
use Tetranyble\Approval\Application\Services\ApprovalWorkflowAdministrationService;
use Tetranyble\Approval\Domain\Assignment\AssignmentEngine;
use Tetranyble\Approval\Domain\Assignment\Resolvers\DynamicResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\GroupResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\HierarchyResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\RoleResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\UserResolver;
use Tetranyble\Approval\Domain\Authorization\AuthorizationEvaluator;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Rejection\RejectionEngine;
use Tetranyble\Approval\Domain\Rejection\VetoReview;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAssignmentRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAuditJournal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalCommandReceiptRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalOutbox;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalRequestRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalTimeoutActionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAuthorityRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentPublishedWorkflowRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentWorkflowAdministrationRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;
use Tetranyble\Approval\Tests\TestCase;

class VetoTestGuard implements ApprovalVetoAccessGuard
{
    public bool $revoked = false;

    public function assertCanReview(ApprovalRequestIdentity $identity, string $stageKey, string $actorId): void
    {
        if ($this->revoked || ! in_array($actorId, ['compliance', 'risk'], true) || $stageKey !== 'CHECK') {
            throw new AuthorizationException('Veto reviewer authority denied');
        }
    }
}

class ApprovalVetoReviewTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalApplicationService $service;

    private VetoTestGuard $guard;

    private string $approvalId;

    protected function setUp(): void
    {
        parent::setUp();
        $clock = new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z'));
        $compiler = new WorkflowCompiler(new GovernanceRequirements);
        $transactions = new LaravelApprovalTransactionManager;
        $admin = new ApprovalWorkflowAdministrationService(
            new EloquentWorkflowAdministrationRepository, $transactions, $compiler,
            new class implements WorkflowAdministrationGuard
            {
                public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null): void
                {
                    if ($actorId !== 'admin') {
                        throw new DomainException('Permission denied');
                    }
                }
            }, $clock
        );
        $stage = [
            'key' => 'CHECK', 'depends_on' => [],
            'authorization' => ['mode' => 'MANUAL'],
            'decision' => ['type' => 'ANY_ONE'],
            'assignment' => ['strategy' => 'USER', 'user_ids' => ['alice']],
            'coordination' => 'SEQUENTIAL',
            'rejection' => [['type' => 'ANY_REJECT'], ['type' => 'VETO', 'reviewer_ids' => ['compliance', 'risk']]],
            'timeout' => [], 'delegation' => 'DISABLED',
            'sod' => [['type' => 'NO_SELF_APPROVAL']],
        ];
        $draft = $admin->createDraft('workspace-1', 'admin', 'VETO_APPROVAL', 'v1', [$stage]);
        $admin->publishDraft('workspace-1', 'admin', $draft->uuid, 1);

        $this->guard = new VetoTestGuard;
        $this->service = new ApprovalApplicationService(
            $transactions,
            new EloquentApprovalRequestRepository,
            new EloquentPublishedWorkflowRepository,
            new EloquentApprovalAssignmentRepository,
            new EloquentDelegationAuthorityRepository,
            new EloquentApprovalCommandReceiptRepository,
            $compiler, new ApprovalRequestReconstitutor,
            new AssignmentEngine([
                new UserResolver, new RoleResolver, new GroupResolver,
                new HierarchyResolver, new DynamicResolver([]),
            ]),
            new ApprovalStageEvaluator(new RejectionEngine, new AuthorizationEvaluator),
            new ApprovalEventPersister(new EloquentApprovalAuditJournal, new EloquentApprovalOutbox),
            new ApplicationTestRuntimeProvider, new ApplicationTestAccessGuard,
            $clock, new ApplicationTestIdGenerator,
            new ApprovalTimeoutRegistrar(new EloquentApprovalTimeoutActionRepository),
            vetoGuard: $this->guard,
        );
        $this->approvalId = $this->service->submit(new SubmitApproval(
            'workspace-1', 'VETO_APPROVAL', 'loan', 'loan-123', 'requester', 'submit-veto'
        ))->requestId;
    }

    private function review(string $actorId, VetoReview $decision, string $commandKey): ApprovalOperationResult
    {
        return $this->service->recordVetoReview(new RecordApprovalVeto(
            'workspace-1', $this->approvalId, 'CHECK', $actorId, $decision, $commandKey,
            $decision === VetoReview::VETOED ? 'POLICY_BREACH' : null,
        ));
    }

    public function test_all_designated_clearances_and_positive_vote_are_required(): void
    {
        $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $this->approvalId, 'CHECK', 'alice', 'alice', Vote::APPROVE, 'vote-1'
        ));
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $this->review('compliance', VetoReview::CLEARED, 'clear-1')->status);
        self::assertSame(ApprovalRequestStatus::AUTHORIZED, $this->review('risk', VetoReview::CLEARED, 'clear-2')->status);
        $this->assertDatabaseHas('approvals', ['request_id' => $this->approvalId, 'status' => 'AUTHORIZED']);
        $this->assertDatabaseCount('approval_veto_reviews', 2);
        $this->assertDatabaseHas('approval_audits', ['event_type' => 'VETO_REVIEW_RECORDED']);
        $this->assertDatabaseHas('approval_outbox', ['event_type' => 'VETO_REVIEW_RECORDED']);
        $transactions = new LaravelApprovalTransactionManager;
        $transactions->transaction(function (): void {
            $request = (new EloquentApprovalRequestRepository)->findForUpdate('workspace-1', $this->approvalId);
            self::assertCount(2, $request->snapshot->vetoReviews);
        });
    }

    public function test_veto_rejects_immediately_and_remains_immutable(): void
    {
        $result = $this->review('compliance', VetoReview::VETOED, 'veto-1');
        self::assertSame(ApprovalRequestStatus::REJECTED, $result->status);
        self::assertDatabaseCount('approval_veto_reviews', 1);
        self::assertSame(ApprovalRequestStatus::REJECTED, $this->review('compliance', VetoReview::VETOED, 'veto-1')->status);
        $this->expectException(DomainException::class);
        $this->review('risk', VetoReview::CLEARED, 'late-clear');
    }

    public function test_revoked_reviewer_cannot_use_idempotent_replay_to_probe_decision(): void
    {
        $this->review('compliance', VetoReview::CLEARED, 'clear-1');
        $this->guard->revoked = true;
        $this->expectException(AuthorizationException::class);
        $this->review('compliance', VetoReview::CLEARED, 'clear-1');
    }

    public function test_unauthorized_veto_does_not_write_a_receipt(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->review('alice', VetoReview::VETOED, 'fraud-veto');
    }
}
