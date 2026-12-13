<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflowDraft;

/** @extends Factory<ApprovalWorkflowDraft> */
final class ApprovalWorkflowDraftFactory extends Factory
{
    protected $model = ApprovalWorkflowDraft::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'workflow_key' => 'LOAN',
            'version_id' => $this->faker->uuid(),
            'definition' => fn (array $attributes): array => ApprovalWorkflowFactory::workflowDefinition(
                $attributes['workspace_id'], $attributes['workflow_key'], $attributes['version_id'],
            ),
            'content_hash' => fn (array $attributes): string => WorkflowDefinition::fromArray($attributes['definition'])->contentHash,
            'draft_revision' => 1,
            'status' => 'DRAFT',
            'published_workflow_id' => null,
            'created_by' => 'admin', 'updated_by' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ];
    }
}
