<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\RecordApprovalExceptionReview;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Configuration\ApprovalRequestReconstitutor;
use Tetranyble\Approval\Application\Configuration\GovernanceRequirements;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Application\Port\Out\ApprovalExceptionReviewGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Services\ApprovalApplicationService;
use Tetranyble\Approval\Application\Services\ApprovalEventPersister;
use Tetranyble\Approval\Application\Services\ApprovalExceptionReviewRegistrar;
use Tetranyble\Approval\Application\Services\ApprovalStageEvaluator;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutRegistrar;
use Tetranyble\Approval\Domain\Assignment\AssignmentEngine;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Assignment\Resolvers\DynamicResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\GroupResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\HierarchyResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\RoleResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\UserResolver;
use Tetranyble\Approval\Domain\Authorization\AuthorizationEvaluator;
use Tetranyble\Approval\Domain\Authorization\AutomatedEvaluation;
use Tetranyble\Approval\Domain\Authorization\AutomatedOutcome;
use Tetranyble\Approval\Domain\Authorization\AutomatedRule;
use Tetranyble\Approval\Domain\Authorization\AutomationFacts;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Rejection\RejectionEngine;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAssignmentRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAuditJournal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalCommandReceiptRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalExceptionReviewRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalOutbox;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalRequestRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalTimeoutActionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAuthorityRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentPublishedWorkflowRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;
use Tetranyble\Approval\Tests\TestCase;

class ReviewableRule implements AutomatedRule
{
    public function key(): string
    {
        return 'REVIEWABLE_RULE';
    }

    public function version(): int
    {
        return 1;
    }

    public function evaluate(AutomationFacts $facts): AutomatedEvaluation
    {
        return match ($facts->string('risk')) {
            'REVIEW' => new AutomatedEvaluation(AutomatedOutcome::REVIEW, 'RISK_REQUIRES_REVIEW'),
            'PASS' => new AutomatedEvaluation(AutomatedOutcome::PASS, 'RULE_PASSED'),
            'FAIL' => new AutomatedEvaluation(AutomatedOutcome::FAIL, 'RULE_FAILED'),
            default => throw new DomainException('Unknown risk outcome'),
        };
    }
}

class ExceptionTestRuntimeProvider implements ApprovalRuntimeProvider
{
    public string $risk = 'REVIEW';

    public int $amount = 1_000_000;

    public function submission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData
    {
        return new SubmissionData('maker', new RoutingFacts([]));
    }

    public function stage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
    {
        return new StageData(
            'branch:ikeja',
            new DirectorySnapshot($identity->workspaceId, [
                new Person('maker', $identity->workspaceId, true),
                new Person('requester', $identity->workspaceId, true),
                new Person('alice', $identity->workspaceId, true),
                new Person('compliance', $identity->workspaceId, true),
            ]),
            new AutomationFacts(['risk' => $this->risk, 'amountMinor' => $this->amount]),
        );
    }
}

class ExceptionTestReviewGuard implements ApprovalExceptionReviewGuard
{
    public function assertCanReview(
        ApprovalRequestIdentity $identity, string $stageKey, string $handlerKey,
        string $ruleKey, int $ruleVersion, string $actorId,
    ): void {
        if ($actorId !== 'compliance' || $handlerKey !== 'HUMAN_REVIEW' ||
            $ruleKey !== 'REVIEWABLE_RULE' || $ruleVersion !== 1) {
            throw new DomainException('Exception review authorization denied');
        }
    }
}

class ApprovalExceptionReviewTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalApplicationService $service;

    private ApplicationTestClock $clock;

    private ExceptionTestRuntimeProvider $runtime;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z'));
        $this->runtime = new ExceptionTestRuntimeProvider;
        $transactions = new LaravelApprovalTransactionManager;
        $requests = new EloquentApprovalRequestRepository;
        $workflows = new EloquentPublishedWorkflowRepository;
        $assignments = new EloquentApprovalAssignmentRepository;
        $receipts = new EloquentApprovalCommandReceiptRepository;
        $outbox = new EloquentApprovalOutbox;
        $events = new ApprovalEventPersister(new EloquentApprovalAuditJournal, $outbox);
        $rule = new AuthorizationEvaluator([new ReviewableRule]);
        $stageEvaluator = new ApprovalStageEvaluator(new RejectionEngine, $rule);
        $exceptionRepo = new EloquentApprovalExceptionReviewRepository;
        $registrar = new ApprovalExceptionReviewRegistrar($exceptionRepo, $outbox, $stageEvaluator, $this->runtime);
        $compiler = new WorkflowCompiler(
            new GovernanceRequirements,
            registeredReviewHandlers: ['HUMAN_REVIEW'],
            registeredAutomatedRuleVersions: ['REVIEWABLE_RULE@1'],
        );
        $this->service = new ApprovalApplicationService(
            $transactions, $requests, $workflows, $assignments,
            new EloquentDelegationAuthorityRepository, $receipts,
            $compiler, new ApprovalRequestReconstitutor,
            new AssignmentEngine([
                new UserResolver, new RoleResolver, new GroupResolver, new HierarchyResolver, new DynamicResolver([]),
            ]),
            $stageEvaluator, $events, $this->runtime, new ApplicationTestAccessGuard,
            $this->clock, new ApplicationTestIdGenerator,
            new ApprovalTimeoutRegistrar(new EloquentApprovalTimeoutActionRepository),
            $exceptionRepo, $registrar, new ExceptionTestReviewGuard,
        );
    }

    private function publish(bool $hybrid = false, array $timeouts = [], string $assignedPrincipal = 'alice'): void
    {
        $stage = [
            'key' => 'CHECK', 'depends_on' => [],
            'authorization' => ['mode' => $hybrid ? 'HYBRID' : 'RULE_BASED', 'rule_key' => 'REVIEWABLE_RULE', 'rule_version' => 1],
            'decision' => $hybrid ? ['type' => 'ANY_ONE'] : null,
            'assignment' => $hybrid ? ['strategy' => 'USER', 'user_ids' => [$assignedPrincipal]] : null,
            'coordination' => $hybrid ? 'SEQUENTIAL' : null,
            'rejection' => $hybrid ? [['type' => 'ANY_REJECT']] : [],
            'timeout' => $timeouts, 'delegation' => 'DISABLED',
            'sod' => $hybrid ? [['type' => 'NO_SELF_APPROVAL']] : [],
            'on_review' => ['handler_key' => 'HUMAN_REVIEW'],
        ];
        $config = ['workspace_id' => 'workspace-1', 'workflow_key' => 'EXCEPTION', 'version_id' => 'v1', 'stages' => [$stage]];
        $definition = WorkflowDefinition::fromArray($config);
        $workflowId = DB::table('approval_workflows')->insertGetId([
            'uuid' => (string) str()->ulid(),
            'workspace_id' => $definition->workspaceId, 'workflow_key' => $definition->workflowKey,
            'version_id' => $definition->versionId, 'definition' => json_encode($config, JSON_THROW_ON_ERROR),
            'content_hash' => $definition->contentHash, 'published_at' => '2026-12-13 10:00:00.000000',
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

    private function submit(): string
    {
        return $this->service->submit(new SubmitApproval(
            'workspace-1', 'EXCEPTION', 'loan', 'loan-42', 'requester', 'submit-1'
        ))->requestId;
    }

    private function review(string $requestId, ExceptionReviewDecision $decision, string $key = 'review-1', string $actor = 'compliance')
    {
        return $this->service->recordExceptionReview(new RecordApprovalExceptionReview(
            'workspace-1', $requestId, 'CHECK', $actor, $decision,
            $decision === ExceptionReviewDecision::ALLOW ? 'REVIEW_JUSTIFIED' : 'REVIEW_DENIED', $key,
        ));
    }

    public function test_rule_based_review_is_durable_and_allow_authorizes(): void
    {
        $this->publish();
        $id = $this->submit();
        $this->assertDatabaseHas('approval_exception_reviews', ['stage_key' => 'CHECK', 'status' => 'PENDING']);
        $tasks = (new EloquentApprovalExceptionReviewRepository)->pendingForHandler('workspace-1', 'HUMAN_REVIEW');
        $this->assertCount(1, $tasks);
        $this->assertSame($id, $tasks[0]->requestId);
        $this->assertDatabaseHas('approval_outbox', ['event_type' => 'APPROVAL_EXCEPTION_REVIEW_REQUIRED']);
        $result = $this->review($id, ExceptionReviewDecision::ALLOW);
        $this->assertSame(ApprovalRequestStatus::AUTHORIZED, $result->status);
        $this->assertDatabaseHas('approval_exception_reviews', ['status' => 'ALLOW', 'reviewer_id' => 'compliance']);
        $this->assertSame([], (new EloquentApprovalExceptionReviewRepository)->pendingForHandler('workspace-1', 'HUMAN_REVIEW'));
        $this->assertDatabaseHas('approval_audits', ['event_type' => 'EXCEPTION_REVIEW_RECORDED']);
        $this->assertDatabaseHas('approval_outbox', ['event_type' => 'EXCEPTION_REVIEW_RECORDED']);
        $this->assertSame(0, DB::table('approval_votes')->count());
        $replayed = $this->review($id, ExceptionReviewDecision::ALLOW);
        $this->assertTrue($replayed->replayed);
        $this->assertSame(1, DB::table('approval_exception_reviews')->count());
    }

    public function test_denial_rejects_workflow(): void
    {
        $this->publish();
        $id = $this->submit();
        $result = $this->review($id, ExceptionReviewDecision::DENY);
        $this->assertSame(ApprovalRequestStatus::REJECTED, $result->status);
        $this->assertDatabaseHas('approval_stages', ['stage_key' => 'CHECK', 'status' => 'REJECTED']);
    }

    public function test_hybrid_still_needs_original_human_quorum(): void
    {
        $this->publish(hybrid: true);
        $id = $this->submit();
        $this->assertSame(ApprovalRequestStatus::IN_PROGRESS, $this->review($id, ExceptionReviewDecision::ALLOW)->status);
        $outcome = $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $id, 'CHECK', 'alice', 'alice', Vote::APPROVE, 'vote-1'
        ));
        $this->assertSame(ApprovalRequestStatus::AUTHORIZED, $outcome->status);
    }

    public function test_rule_fail_and_fact_drift_cannot_be_overridden(): void
    {
        $this->publish();
        $id = $this->submit();
        $this->runtime->risk = 'FAIL';
        try {
            $this->review($id, ExceptionReviewDecision::ALLOW);
            $this->fail('FAIL must never be overridden');
        } catch (DomainException $e) {
            $this->assertSame(0, DB::table('approval_exception_reviews')->where('status', 'ALLOW')->count());
        }
        $this->runtime->risk = 'REVIEW';
        $this->runtime->amount++;
        $this->expectException(DomainException::class);
        $this->review($id, ExceptionReviewDecision::ALLOW);
    }

    public function test_untrusted_reviewer_does_not_mutate_database(): void
    {
        $this->publish();
        $id = $this->submit();
        $this->expectException(DomainException::class);
        try {
            $this->review($id, ExceptionReviewDecision::ALLOW, 'bad', 'alice');
        } finally {
            $this->assertSame('PENDING', DB::table('approval_exception_reviews')->value('status'));
        }
    }

    public function test_late_review_commits_expiry_and_cancels_task(): void
    {
        $this->publish(timeouts: [
            ['id' => 'expiry', 'type' => 'EXPIRE', 'after_seconds' => 3600],
        ]);
        $id = $this->submit();
        $this->clock->current = $this->clock->current->modify('+2 hours');
        $outcome = $this->review($id, ExceptionReviewDecision::ALLOW);
        $this->assertSame(ApprovalRequestStatus::EXPIRED, $outcome->status);
        $this->assertDatabaseHas('approval_exception_reviews', ['status' => 'CANCELLED']);
    }

    public function test_pass_does_not_create_exception_review_task(): void
    {
        $this->runtime->risk = 'PASS';
        $this->publish();
        $result = $this->service->submit(new SubmitApproval(
            'workspace-1', 'EXCEPTION', 'loan', 'loan-pass', 'requester', 'submit-pass'
        ));
        $this->assertSame(ApprovalRequestStatus::AUTHORIZED, $result->status);
        $this->assertDatabaseCount('approval_exception_reviews', 0);
    }

    public function test_rule_fail_cannot_open_review_exception(): void
    {
        $this->runtime->risk = 'FAIL';
        $this->publish();
        $result = $this->service->submit(new SubmitApproval(
            'workspace-1', 'EXCEPTION', 'loan', 'loan-fail', 'requester', 'submit-fail'
        ));
        $this->assertSame(ApprovalRequestStatus::REJECTED, $result->status);
        $this->assertDatabaseCount('approval_exception_reviews', 0);
    }

    public function test_duplicate_review_with_new_key_cannot_change_outcome(): void
    {
        $this->publish();
        $id = $this->submit();
        $this->review($id, ExceptionReviewDecision::ALLOW);
        $this->expectException(DomainException::class);
        $this->review($id, ExceptionReviewDecision::DENY, 'conflicting-review');
    }

    public function test_hybrid_exception_reviewer_cannot_own_an_uncast_slot(): void
    {
        $this->publish(hybrid: true, assignedPrincipal: 'compliance');
        $id = $this->submit();
        // The guard permits compliance, but the frozen COMMITTEE slot disqualifies that reviewer.
        $this->expectException(DomainException::class);
        $this->review($id, ExceptionReviewDecision::ALLOW, 'slot-reuse', 'compliance');
    }
}
