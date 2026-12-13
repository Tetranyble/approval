<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflowHead;

/** @extends Factory<ApprovalWorkflowHead> */
final class ApprovalWorkflowHeadFactory extends Factory
{
    protected $model = ApprovalWorkflowHead::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'workflow_key' => 'LOAN',
            'active_workflow_id' => null,
            'updated_at' => now(),
        ];
    }
}
