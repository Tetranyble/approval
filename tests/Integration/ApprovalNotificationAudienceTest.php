<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Database\Factories\ApprovalWorkflowFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAssignment;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVote;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflow;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalNotificationAudienceRepository;
use Tetranyble\Approval\Tests\TestCase;

/** Uses real SQLite/PostgreSQL/MySQL tables rather than mocking row projections. */
class ApprovalNotificationAudienceTest extends TestCase
{
    use RefreshDatabase;

    private function setupApproval(string $coordination): Approval
    {
        $definition = ApprovalWorkflowFactory::workflowDefinition('workspace-a', 'LOAN', 'v1');
        $definition['stages'][0]['coordination'] = $coordination;
        $definition['stages'][0]['assignment']['user_ids'] = ['approver-1', 'approver-2'];
        $workflow = ApprovalWorkflow::factory()->withDefinition($definition)->create();
        $approval = Approval::factory()->forWorkflow($workflow)->create(['workspace_id' => 'workspace-a']);
        $stage = ApprovalStage::factory()->forApproval($approval)->create(['stage_key' => 'REVIEW']);
        ApprovalAssignment::factory()->forStage($stage)->create([
            'slots' => [
                ['principal_id' => 'approver-1', 'weight' => 1, 'ordinal' => 0],
                ['principal_id' => 'approver-2', 'weight' => 1, 'ordinal' => 1],
            ],
        ]);

        return $approval;
    }

    public function test_sequential_turn_moves_to_next_principal_after_voting(): void
    {
        $approval = $this->setupApproval('SEQUENTIAL');
        $repo = new EloquentApprovalNotificationAudienceRepository;
        self::assertSame(['approver-1'], $repo->actionablePrincipals(
            'workspace-a', $approval->request_id, 'REVIEW', 'STAGE_ACTIVE'
        ));
        ApprovalVote::factory()->create([
            'approval_id' => $approval->id,
            'workspace_id' => 'workspace-a',
            'stage_key' => 'REVIEW',
            'principal_id' => 'approver-1',
            'actor_id' => 'approver-1',
        ]);
        self::assertSame(['approver-2'], $repo->actionablePrincipals(
            'workspace-a', $approval->request_id, 'REVIEW', 'DECISION_RECORDED'
        ));
        self::assertSame([], $repo->actionablePrincipals('other', $approval->request_id, 'REVIEW', 'DECISION_RECORDED'));
        DB::table('approval_stages')->where('approval_id', $approval->id)->update(['status' => 'APPROVED']);
        self::assertSame([], $repo->actionablePrincipals('workspace-a', $approval->request_id, 'REVIEW', 'DECISION_RECORDED'));
    }

    public function test_veto_reviewer_is_frozen_to_published_policy_and_workspace(): void
    {
        $definition = ApprovalWorkflowFactory::workflowDefinition('workspace-a', 'LOAN', 'v1');
        $definition['stages'][0]['rejection'][] = ['type' => 'VETO', 'reviewer_ids' => ['compliance', 'risk']];
        $workflow = ApprovalWorkflow::factory()->withDefinition($definition)->create();
        $approval = Approval::factory()->forWorkflow($workflow)->create(['workspace_id' => 'workspace-a']);
        ApprovalStage::factory()->forApproval($approval)->create(['stage_key' => 'REVIEW']);
        $repo = new EloquentApprovalNotificationAudienceRepository;
        self::assertSame(['compliance', 'risk'], $repo->pendingVetoReviewers('workspace-a', $approval->request_id, 'REVIEW'));
        self::assertSame([], $repo->pendingVetoReviewers('other', $approval->request_id, 'REVIEW'));
    }

    public function test_parallel_stage_notifies_every_pending_principal_once_at_activation(): void
    {
        $approval = $this->setupApproval('PARALLEL');
        $repo = new EloquentApprovalNotificationAudienceRepository;
        self::assertSame(['approver-1', 'approver-2'], $repo->actionablePrincipals(
            'workspace-a', $approval->request_id, 'REVIEW', 'STAGE_ACTIVE'
        ));
        self::assertSame([], $repo->actionablePrincipals(
            'workspace-a', $approval->request_id, 'REVIEW', 'DECISION_RECORDED'
        ));
    }
}
