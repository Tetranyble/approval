<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflow;

/** @extends Factory<Approval> */
class ApprovalFactory extends Factory
{
    protected $model = Approval::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'request_id' => $this->faker->uuid(),
            'workflow_key' => 'LOAN',
            'workflow_version_id' => 'v1',
            'workflow_hash' => fn (array $attributes): string => WorkflowDefinition::fromArray(
                ApprovalWorkflowFactory::workflowDefinition($attributes['workspace_id'], $attributes['workflow_key'], $attributes['workflow_version_id'])
            )->contentHash,
            'subject_type' => 'loan',
            'subject_id' => $this->faker->uuid(),
            'requester_id' => 'requester-1',
            'maker_id' => 'maker-1',
            'status' => ApprovalRequestStatus::IN_PROGRESS->value,
            'routing_facts' => [],
            'domain_revision' => 1,
            'storage_version' => 1,
            'last_changed_at' => now(),
        ];
    }

    public function forWorkflow(ApprovalWorkflow $workflow): static
    {
        return $this->connection($workflow->getConnectionName())->state([
            'workspace_id' => $workflow->workspace_id,
            'workflow_key' => $workflow->workflow_key,
            'workflow_version_id' => $workflow->version_id,
            'workflow_hash' => $workflow->content_hash,
        ]);
    }

    public function authorized(): static
    {
        return $this->state(['status' => ApprovalRequestStatus::AUTHORIZED->value]);
    }

    public function rejected(): static
    {
        return $this->state(['status' => ApprovalRequestStatus::REJECTED->value]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => ApprovalRequestStatus::CANCELLED->value]);
    }
}
