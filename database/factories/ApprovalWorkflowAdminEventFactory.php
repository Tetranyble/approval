<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflowAdminEvent;

/** @extends Factory<ApprovalWorkflowAdminEvent> */
final class ApprovalWorkflowAdminEventFactory extends Factory
{
    protected $model = ApprovalWorkflowAdminEvent::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'workflow_key' => 'LOAN',
            'version_id' => $this->faker->uuid(),
            'operation' => 'DRAFT_CREATED',
            'actor_id' => 'admin',
            'details' => ['revision' => 1],
            'occurred_at' => now(),
        ];
    }
}
