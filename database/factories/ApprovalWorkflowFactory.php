<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflow;

/** @extends Factory<ApprovalWorkflow> */
class ApprovalWorkflowFactory extends Factory
{
    protected $model = ApprovalWorkflow::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'workflow_key' => 'LOAN',
            'version_id' => $this->faker->uuid(),
            'definition' => fn (array $attributes): array => self::workflowDefinition(
                $attributes['workspace_id'],
                $attributes['workflow_key'],
                $attributes['version_id'],
            ),
            'content_hash' => fn (array $attributes): string => WorkflowDefinition::fromArray($attributes['definition'])->contentHash,
            'published_at' => now()->subHour(),
        ];
    }

    public static function workflowDefinition(string $workspace, string $key, string $version): array
    {
        return [
            'workspace_id' => $workspace,
            'workflow_key' => $key,
            'version_id' => $version,
            'stages' => [[
                'key' => 'REVIEW',
                'depends_on' => [],
                'authorization' => ['mode' => 'MANUAL'],
                'decision' => ['type' => 'ANY_ONE'],
                'assignment' => ['strategy' => 'USER', 'user_ids' => ['approver-1']],
                'coordination' => 'SEQUENTIAL',
                'rejection' => [['type' => 'ANY_REJECT']],
                'timeout' => [],
                'delegation' => 'DISABLED',
                'sod' => [['type' => 'NO_SELF_APPROVAL']],
            ]],
        ];
    }

    public function withDefinition(array $definition): static
    {
        $workflow = WorkflowDefinition::fromArray($definition);

        return $this->state([
            'workspace_id' => $workflow->workspaceId,
            'workflow_key' => $workflow->workflowKey,
            'version_id' => $workflow->versionId,
            'definition' => $definition,
            'content_hash' => $workflow->contentHash,
        ]);
    }
}
