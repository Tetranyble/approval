<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAssignment;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAudit;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalBusinessExecution;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalExceptionReviewTask;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxRedrive;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalTimeoutAction;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVetoReview;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVote;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflow;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflowHead;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalPublicIdRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalQueryRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalRequestRepository;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalWorkspaceIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_children_cannot_be_reassigned_to_another_workspace(): void
    {
        $approval = Approval::factory()->create(['workspace_id' => 'workspace-one']);
        $stage = ApprovalStage::factory()->forApproval($approval)->create();
        $assignment = ApprovalAssignment::factory()->forStage($stage)->create();
        $children = [
            $stage,
            $assignment,
            ApprovalVote::factory()->forStage($stage)->create(),
            ApprovalAudit::factory()->forApproval($approval)->create(),
            ApprovalVetoReview::factory()->forStage($stage)->create(),
            ApprovalExceptionReviewTask::factory()->forStage($stage)->create(),
            ApprovalTimeoutAction::factory()->forStage($stage)->create(),
        ];
        foreach ($children as $child) {
            $this->assertForeignKeyRejected(fn () => DB::table($child->getTable())
                ->where('id', $child->getKey())->update(['workspace_id' => 'workspace-two']));
        }
        $slot = DB::table('approval_assignment_slots')->where('approval_id', $approval->id)->first();
        self::assertNotNull($slot);
        $this->assertForeignKeyRejected(fn () => DB::table('approval_assignment_slots')
            ->where('id', $slot->id)->update(['workspace_id' => 'workspace-two']));
    }

    public function test_workflow_head_cannot_point_to_another_workspace_or_workflow(): void
    {
        $workflow = ApprovalWorkflow::factory()->create(['workspace_id' => 'workspace-one', 'workflow_key' => 'LOAN']);
        $head = ApprovalWorkflowHead::factory()->create([
            'workspace_id' => 'workspace-one', 'workflow_key' => 'LOAN', 'active_workflow_id' => $workflow->id,
        ]);
        $other = ApprovalWorkflow::factory()->create(['workspace_id' => 'workspace-two', 'workflow_key' => 'LOAN']);
        $differentKey = ApprovalWorkflow::factory()->create(['workspace_id' => 'workspace-one', 'workflow_key' => 'OTHER']);
        foreach ([$other, $differentKey] as $foreign) {
            $this->assertForeignKeyRejected(fn () => DB::table('approval_workflow_heads')
                ->where('id', $head->id)->update(['active_workflow_id' => $foreign->id]));
        }
    }

    public function test_execution_and_redrive_cannot_reference_foreign_workspace_outbox(): void
    {
        $approval = Approval::factory()->authorized()->create(['workspace_id' => 'workspace-one']);
        $event = ApprovalOutboxMessage::factory()->forApproval($approval)->create(['event_type' => 'REQUEST_AUTHORIZED']);
        $execution = ApprovalBusinessExecution::factory()->forAuthorizedApproval($approval, $event)->create();
        $redrive = ApprovalOutboxRedrive::factory()->forOutbox($event)->create();
        foreach ([$execution, $redrive] as $child) {
            $this->assertForeignKeyRejected(fn () => DB::table($child->getTable())
                ->where('id', $child->getKey())->update(['workspace_id' => 'workspace-two']));
        }
    }

    public function test_public_and_private_lookups_require_exact_workspace_even_with_case_insensitive_database(): void
    {
        $approval = Approval::factory()->create(['workspace_id' => 'Workspace-One']);
        $public = new EloquentApprovalPublicIdRepository;
        $queries = new EloquentApprovalQueryRepository;
        self::assertSame($approval->request_id, $public->internalRequestId('Workspace-One', $approval->uuid));
        self::assertNull($public->internalRequestId('workspace-one', $approval->uuid));
        self::assertNull($public->publicRequestUuid('workspace-one', $approval->request_id));
        self::assertNull($queries->find('workspace-one', $approval->request_id));
        self::assertNull(DB::transaction(fn () => (new EloquentApprovalRequestRepository)
            ->findForUpdate('workspace-one', $approval->request_id)));
    }

    private function assertForeignKeyRejected(callable $operation): void
    {
        // A savepoint keeps PostgreSQL usable after an expected constraint failure.
        try {
            DB::transaction($operation);
            self::fail('Cross-workspace relationship was accepted');
        } catch (QueryException $exception) {
            self::assertContains((string) ($exception->errorInfo[0] ?? ''), ['23000', '23503']);
        }
    }
}
