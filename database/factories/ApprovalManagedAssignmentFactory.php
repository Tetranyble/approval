<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalManagedAssignment;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflowHead;

/** @extends Factory<ApprovalManagedAssignment> */
final class ApprovalManagedAssignmentFactory extends Factory
{
    protected $model = ApprovalManagedAssignment::class;

    public function definition(): array
    {
        $key = 'WORKFLOW_'.strtoupper(bin2hex(random_bytes(5)));

        return [
            'workspace_id' => 'workspace-test',
            'workflow_key' => function (array $attributes) use ($key): string {
                $head = ApprovalWorkflowHead::factory()->create(['workspace_id' => $attributes['workspace_id'], 'workflow_key' => $key]);

                return $head->workflow_key;
            },
            'stage_key' => 'SIGN_OFF',
            'revision' => 1,
            'actors' => ['REVIEWER' => 'employee-001'],
            'updated_at' => now(),
        ];
    }
}
