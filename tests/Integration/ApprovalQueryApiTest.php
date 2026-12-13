<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Services\ApprovalQueryService;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAssignment;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAssignmentSlot;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAudit;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalExceptionReviewTask;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVote;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalQueryRepository;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalQueryApiTest extends TestCase
{
    use RefreshDatabase;

    private function queries(?ApprovalReadAccessGuard $guard = null): ApprovalQueryService
    {
        return new ApprovalQueryService(new EloquentApprovalQueryRepository, $guard ?? $this->guard());
    }

    private function guard(): ApprovalReadAccessGuard
    {
        return new class implements ApprovalReadAccessGuard
        {
            public function assertCanList(string $workspaceId, string $actorId): void {}

            public function assertCanView(ApprovalRequestIdentity $identity, string $actorId): void {}

            public function assertCanViewHistory(ApprovalRequestIdentity $identity, string $actorId): void {}

            public function assertCanViewInbox(string $workspaceId, string $actorId): void {}

            public function canViewExceptionTask(
                ApprovalRequestIdentity $identity, string $stageKey, string $handlerKey,
                string $ruleKey, int $ruleVersion, string $actorId,
            ): bool {
                return $handlerKey === 'HUMAN_REVIEW' && $actorId === 'reviewer';
            }
        };
    }

    public function test_search_and_show_are_workspace_scoped_with_keyset_pagination(): void
    {
        $first = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        $second = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        Approval::factory()->create(['workspace_id' => 'workspace-b']);

        $queries = $this->queries();
        self::assertNull($queries->find('workspace-a', 'missing', 'manager'));
        self::assertNull($queries->find('workspace-b', (string) $first->request_id, 'manager'));
        self::assertSame($first->request_id, $queries->find('workspace-a', $first->request_id, 'manager')['request_id']);

        $page1 = $queries->search('workspace-a', 'manager', null, null, 1);
        self::assertCount(1, $page1['items']);
        self::assertSame($second->request_id, $page1['items'][0]['request_id']);
        self::assertNotNull($page1['next_cursor']);
        $page2 = $queries->search('workspace-a', 'manager', null, $page1['next_cursor'], 1);
        self::assertSame($first->request_id, $page2['items'][0]['request_id']);
        self::assertNull($page2['next_cursor']);
    }

    public function test_assignment_factory_indexes_frozen_slots_and_inbox_hides_completed_votes(): void
    {
        $request = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        $stage = ApprovalStage::factory()->forApproval($request)->create(['stage_key' => 'MANAGER']);
        $assignment = ApprovalAssignment::factory()->forStage($stage)->create([
            'slots' => [
                ['principal_id' => 'alice', 'weight' => 1, 'ordinal' => 0],
                ['principal_id' => 'bob', 'weight' => 1, 'ordinal' => 1],
            ],
        ]);
        self::assertSame(2, ApprovalAssignmentSlot::query()->where('approval_id', $request->id)->count());
        $queries = $this->queries();
        self::assertCount(1, $queries->inbox('workspace-a', 'alice', null, 20)['items']);
        self::assertCount(0, $queries->inbox('workspace-b', 'alice', null, 20)['items']);
        ApprovalVote::factory()->forStage($stage)->create(['principal_id' => 'alice', 'actor_id' => 'alice']);
        self::assertCount(0, $queries->inbox('workspace-a', 'alice', null, 20)['items']);
        self::assertCount(1, $queries->inbox('workspace-a', 'bob', null, 20)['items']);
        $stage->update(['status' => 'APPROVED']);
        self::assertCount(0, $queries->inbox('workspace-a', 'bob', null, 20)['items']);
    }

    public function test_history_is_workspace_scoped_and_ordered(): void
    {
        $request = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        ApprovalAudit::factory()->forApproval($request)->create(['event_sequence' => 1]);
        ApprovalAudit::factory()->forApproval($request)->create(['event_sequence' => 2]);
        $queries = $this->queries();
        self::assertNull($queries->history('workspace-b', $request->request_id, 'manager', null, 20));
        $one = $queries->history('workspace-a', $request->request_id, 'manager', null, 1);
        self::assertSame(2, $one['items'][0]['sequence']);
        $two = $queries->history('workspace-a', $request->request_id, 'manager', $one['next_cursor'], 1);
        self::assertSame(1, $two['items'][0]['sequence']);
    }

    public function test_exception_inbox_returns_only_guard_approved_pending_tasks(): void
    {
        $a = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        $s = ApprovalStage::factory()->forApproval($a)->create(['stage_key' => 'RISK']);
        ApprovalExceptionReviewTask::factory()->forStage($s)->create(['handler_key' => 'HUMAN_REVIEW']);
        $b = Approval::factory()->create(['workspace_id' => 'workspace-b']);
        $otherStage = ApprovalStage::factory()->forApproval($b)->create(['stage_key' => 'RISK']);
        ApprovalExceptionReviewTask::factory()->forStage($otherStage)->create();
        $q = $this->queries();
        self::assertCount(1, $q->exceptionInbox('workspace-a', 'reviewer', null, 20)['items']);
        self::assertCount(0, $q->exceptionInbox('workspace-a', 'other-actor', null, 20)['items']);
        $s->update(['status' => 'APPROVED']);
        self::assertCount(0, $q->exceptionInbox('workspace-a', 'reviewer', null, 20)['items']);
    }

    public function test_read_guard_denial_is_not_silently_swallowed(): void
    {
        $request = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        $guard = $this->guard();
        $denial = new class($guard) implements ApprovalReadAccessGuard
        {
            public function __construct(private ApprovalReadAccessGuard $other) {}

            public function assertCanList(string $workspaceId, string $actorId): void
            {
                throw new AuthorizationException;
            }

            public function assertCanView(ApprovalRequestIdentity $identity, string $actorId): void
            {
                throw new AuthorizationException;
            }

            public function assertCanViewHistory(ApprovalRequestIdentity $identity, string $actorId): void
            {
                throw new AuthorizationException;
            }

            public function assertCanViewInbox(string $workspaceId, string $actorId): void
            {
                throw new AuthorizationException;
            }

            public function canViewExceptionTask(ApprovalRequestIdentity $identity, string $stageKey, string $handlerKey, string $ruleKey, int $ruleVersion, string $actorId): bool
            {
                return false;
            }
        };
        $this->expectException(AuthorizationException::class);
        $this->queries($denial)->find('workspace-a', $request->request_id, 'unauthorized');
    }
}
