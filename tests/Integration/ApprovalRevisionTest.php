<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Commands\CancelApproval;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\RequestApprovalRevision;
use Tetranyble\Approval\Application\Commands\ResubmitApproval;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalIdGenerator;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Services\ApprovalApplicationService;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Request\RevisionDisposition;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalRevisionTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalApplicationService $service;

    private ApplicationTestClock $clock;

    private ApplicationTestRuntimeProvider $runtime;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new ApplicationTestClock(new DateTimeImmutable('2026-12-12T12:00:00Z'));
        $this->runtime = new class extends ApplicationTestRuntimeProvider
        {
            public string $hash = '';

            public function submission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData
            {
                $result = parent::submission($command, $at);
                $result->signatureFingerprint = $this->hash;

                return $result;
            }

            public function stage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
            {
                $result = parent::stage($identity, $stageKey, $at);
                $result->signatureFingerprint = $this->hash;

                return $result;
            }
        };
        $this->runtime->hash = hash('sha256', 'amount:100');
        $this->app->instance(ApprovalRuntimeProvider::class, $this->runtime);
        $this->app->instance(ApprovalClock::class, $this->clock);
        $this->app->instance(ApprovalIdGenerator::class, new ApplicationTestIdGenerator);
        $this->app->instance(ApprovalAccessGuard::class, new class extends ApplicationTestAccessGuard
        {
            public function assertCanVote(ApprovalRequestIdentity $identity, string $stageKey, string $actorId): void
            {
                if ($actorId !== 'requester') {
                    parent::assertCanVote($identity, $stageKey, $actorId);
                }
            }
        });
        $this->service = $this->app->make(ApprovalApplicationService::class);
    }

    private function publish(string $policy = 'PRESERVE_UNCHANGED', bool $defer = false, array $timeout = []): void
    {
        $data = [
            'workspace_id' => 'workspace-1', 'workflow_key' => 'REQUISITION', 'version_id' => 'v1',
            'stages' => [[
                'key' => 'SIGN_OFF', 'depends_on' => [], 'authorization' => ['mode' => 'MANUAL'],
                'decision' => ['type' => 'ALL'],
                'assignment' => ['strategy' => 'USER', 'user_ids' => ['requester', 'alice', 'bob']],
                'coordination' => 'PARALLEL', 'rejection' => [['type' => 'ANY_REJECT']],
                'timeout' => $timeout, 'delegation' => 'DISABLED', 'sod' => [],
                'requester_auto_sign' => true, 'revision_policy' => $policy, 'allow_defer' => $defer,
                'allow_cancel' => false, 'allow_abstain' => false, 'require_rejection_reason' => true,
            ]],
        ];
        $definition = WorkflowDefinition::fromArray($data);
        $id = DB::table('approval_workflows')->insertGetId([
            'uuid' => (string) str()->ulid(), 'workspace_id' => $definition->workspaceId,
            'workflow_key' => $definition->workflowKey, 'version_id' => $definition->versionId,
            'definition' => json_encode($data, JSON_THROW_ON_ERROR), 'content_hash' => $definition->contentHash,
            'published_at' => '2026-12-12 10:00:00.000000',
        ]);
        DB::table('approval_workflow_heads')->insert([
            'uuid' => (string) str()->ulid(), 'workspace_id' => $definition->workspaceId,
            'workflow_key' => $definition->workflowKey, 'active_workflow_id' => $id,
            'updated_at' => '2026-12-12 10:00:00.000000',
        ]);
    }

    private function submit(): string
    {
        return $this->service->submit(new SubmitApproval(
            'workspace-1', 'REQUISITION', 'voucher', 'voucher-1', 'requester', 'submit-1',
        ))->requestId;
    }

    private function vote(string $requestId, string $actor, string $key): ApprovalRequestStatus
    {
        return $this->service->castDecision(new CastApprovalDecision(
            'workspace-1', $requestId, 'SIGN_OFF', $actor, $actor, Vote::APPROVE, $key,
        ))->status;
    }

    private function revise(string $id, RevisionDisposition $disposition = RevisionDisposition::RETURNED): ApprovalRequestStatus
    {
        return $this->service->requestRevision(new RequestApprovalRevision(
            'workspace-1', $id, 'SIGN_OFF', 'bob', $disposition, 'Correct the description.', 'return-1',
        ))->status;
    }

    public function test_requester_is_signed_once_and_return_preserves_original_evidence(): void
    {
        $this->publish();
        $old = $this->submit();
        self::assertSame(1, DB::table('approval_votes')->count());
        $this->assertDatabaseHas('approval_votes', ['actor_id' => 'requester', 'automatic' => true]);
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $this->vote($old, 'alice', 'vote-a'));
        $original = DB::table('approval_votes')->where('actor_id', 'alice')->first();
        self::assertSame(ApprovalRequestStatus::RETURNED, $this->revise($old));
        $this->clock->current = $this->clock->current->modify('+1 minute');
        $command = new ResubmitApproval('workspace-1', $old, 'requester', 'resubmit-1');
        $next = $this->service->resubmit($command);
        self::assertNotSame($old, $next->requestId);
        self::assertSame($next->requestId, $this->service->resubmit($command)->requestId);
        self::assertSame(4, DB::table('approval_votes')->count());
        $this->assertDatabaseHas('approvals', ['request_id' => $next->requestId, 'predecessor_request_id' => $old]);
        $this->assertDatabaseHas('approval_votes', [
            'retained_from_decision_id' => $original->decision_id, 'original_decided_at' => $original->decided_at,
        ]);
        self::assertSame(ApprovalRequestStatus::AUTHORIZED, $this->vote($next->requestId, 'bob', 'vote-b'));
        $this->assertDatabaseHas('approvals', ['request_id' => $old, 'status' => 'RETURNED']);
        $this->assertDatabaseHas('approval_outbox', ['event_type' => 'REQUEST_RESUBMITTED']);
    }

    public function test_material_change_resets_prior_signatures(): void
    {
        $this->publish();
        $old = $this->submit();
        $this->vote($old, 'alice', 'vote-a');
        $this->revise($old);
        $this->runtime->hash = hash('sha256', 'amount:200');
        $next = $this->service->resubmit(new ResubmitApproval('workspace-1', $old, 'requester', 'resubmit-1'));
        self::assertSame(3, DB::table('approval_votes')->count()); // two historical + one new auto-sign
        self::assertSame(0, DB::table('approval_votes')->whereNotNull('retained_from_decision_id')->count());
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $this->vote($next->requestId, 'bob', 'vote-b'));
        self::assertSame(ApprovalRequestStatus::AUTHORIZED, $this->vote($next->requestId, 'alice', 'vote-a2'));
    }

    public function test_deferral_and_reset_policy_never_carry_old_signatures(): void
    {
        $this->publish('RESET', true);
        $old = $this->submit();
        $this->vote($old, 'alice', 'vote-a');
        self::assertSame(ApprovalRequestStatus::DEFERRED, $this->revise($old, RevisionDisposition::DEFERRED));
        $next = $this->service->resubmit(new ResubmitApproval('workspace-1', $old, 'requester', 'resubmit-1'));
        self::assertSame(0, DB::table('approval_votes')->whereNotNull('retained_from_decision_id')->count());
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $this->vote($next->requestId, 'bob', 'vote-b'));
    }

    public function test_returned_attempt_cannot_accept_new_vote(): void
    {
        $this->publish();
        $old = $this->submit();
        $this->revise($old);
        $this->expectException(DomainException::class);
        $this->vote($old, 'alice', 'vote-a');
    }

    public function test_second_successor_is_rejected(): void
    {
        $this->publish();
        $old = $this->submit();
        $this->revise($old);
        $this->service->resubmit(new ResubmitApproval('workspace-1', $old, 'requester', 'resubmit-1'));
        $this->expectException(ConcurrencyConflict::class);
        $this->service->resubmit(new ResubmitApproval('workspace-1', $old, 'requester', 'resubmit-2'));
    }

    public function test_protected_facts_cannot_change_while_signatures_are_pending(): void
    {
        $this->publish();
        $id = $this->submit();
        $this->runtime->hash = hash('sha256', 'amount:200');
        $this->expectException(DomainException::class);
        $this->vote($id, 'alice', 'vote-a');
    }

    public function test_emergency_deadline_wins_over_return(): void
    {
        $this->publish('RESET', true, [['id' => 'EXPIRE_30M', 'type' => 'EXPIRE', 'after_seconds' => 1800]]);
        $id = $this->submit();
        $this->clock->current = $this->clock->current->modify('+30 minutes');
        self::assertSame(ApprovalRequestStatus::EXPIRED, $this->revise($id));
    }

    public function test_cancellation_can_be_disabled_by_workflow(): void
    {
        $this->publish();
        $id = $this->submit();
        $this->expectException(DomainException::class);
        $this->service->cancel(new CancelApproval('workspace-1', $id, 'requester', 'WITHDRAW', 'cancel-1'));
    }
}
