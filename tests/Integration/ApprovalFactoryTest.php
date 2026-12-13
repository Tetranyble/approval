<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAssignment;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAudit;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalCommandReceipt;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalExceptionReviewTask;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalGrant;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalManagedAssignment;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalTimeoutAction;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVetoReview;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVote;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflow;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentPublishedWorkflowRepository;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_factory_can_create_a_record_independently(): void
    {
        foreach ([
            ApprovalWorkflow::class,
            Approval::class,
            ApprovalStage::class,
            ApprovalVote::class,
            ApprovalAssignment::class,
            ApprovalManagedAssignment::class,
            ApprovalAudit::class,
            ApprovalOutboxMessage::class,
            ApprovalCommandReceipt::class,
            ApprovalGrant::class,
            ApprovalVetoReview::class,
            ApprovalTimeoutAction::class,
            ApprovalExceptionReviewTask::class,
        ] as $model) {
            $record = $model::factory()->create();
            self::assertInstanceOf($model, $record);
            $this->assertDatabaseHas($record->getTable(), ['id' => $record->getKey()]);
        }
    }

    public function test_factories_reuse_an_existing_workflow_and_stage(): void
    {
        $workflow = ApprovalWorkflow::factory()->create([
            'workspace_id' => 'workspace-A',
            'workflow_key' => 'REQUISITION',
            'version_id' => 'version-3',
        ]);
        $definition = WorkflowDefinition::fromArray($workflow->definition);
        self::assertSame($definition->contentHash, $workflow->content_hash);
        (new WorkflowCompiler)->compile($definition);
        self::assertSame($workflow->content_hash, (new EloquentPublishedWorkflowRepository)
            ->findPublished('workspace-A', 'REQUISITION', 'version-3')->definition->contentHash);

        $approval = Approval::factory()->forWorkflow($workflow)->create();
        $stage = ApprovalStage::factory()->forApproval($approval)->create();
        $assignment = ApprovalAssignment::factory()->forStage($stage)->create();
        $vote = ApprovalVote::factory()->forStage($stage)->create(['principal_id' => 'alice']);
        $review = ApprovalVetoReview::factory()->forStage($stage)->vetoed()->create();
        $timeout = ApprovalTimeoutAction::factory()->forStage($stage)->create();
        $exception = ApprovalExceptionReviewTask::factory()->forStage($stage)->create();
        $audit = ApprovalAudit::factory()->forApproval($approval)->create();
        $outbox = ApprovalOutboxMessage::factory()->forApproval($approval)->published()->create();
        $receipt = ApprovalCommandReceipt::factory()->forApproval($approval)->create();

        self::assertSame($workflow->content_hash, $approval->workflow_hash);
        self::assertSame('version-3', $assignment->workflow_version_id);
        foreach ([$assignment, $vote, $review, $timeout, $exception] as $child) {
            self::assertSame($approval->getKey(), (int) $child->approval_id);
            self::assertSame($stage->stage_key, $child->stage_key);
        }
        self::assertSame('alice', $vote->actor_id);
        self::assertSame('VETOED', $review->decision);
        self::assertSame($approval->getKey(), (int) $audit->approval_id);
        self::assertSame($approval->workspace_id, $outbox->workspace_id);
        self::assertSame($approval->request_id, $outbox->aggregate_id);
        self::assertSame($approval->request_id, $receipt->result_request_id);
        $this->assertDatabaseCount('approvals', 1);
        $this->assertDatabaseCount('approval_stages', 1);
    }

    public function test_factory_states_and_multiple_records(): void
    {
        $approvals = Approval::factory()->count(3)->authorized()->create();
        self::assertCount(3, $approvals->pluck('request_id')->unique());
        self::assertSame('AUTHORIZED', $approvals->first()->status);

        $stage = ApprovalStage::factory()->forApproval($approvals->first())->waiting()->create();
        self::assertSame('WAITING', $stage->status);
        self::assertNull($stage->activated_at);

        $grant = ApprovalGrant::factory()->expired()->create();
        self::assertTrue($grant->valid_until->isPast());
        self::assertNotNull(ApprovalGrant::factory()->revoked()->create()->revoked_at);
        $failed = ApprovalOutboxMessage::factory()->failed()->create();
        self::assertNull($failed->published_at);
        self::assertSame(1, $failed->attempts);
        self::assertNotNull($failed->last_error);
    }
}
