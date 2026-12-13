<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAssignment;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;

/** @extends Factory<ApprovalAssignment> */
class ApprovalAssignmentFactory extends Factory
{
    protected $model = ApprovalAssignment::class;

    public function definition(): array
    {
        return [
            'stage_key' => 'REVIEW',
            'approval_id' => fn (array $attributes): int => ApprovalStage::factory()->connection($this->connection)->create([
                'stage_key' => $attributes['stage_key'],
            ])->approval_id,
            'workflow_version_id' => fn (array $attributes): string => Approval::on($this->connection)->findOrFail($attributes['approval_id'])->workflow_version_id,
            'scope_key' => 'branch:test',
            'strategy' => AssignmentStrategy::USER->value,
            'resolved_at' => now(),
            'business_ordered' => true,
            'provenance_hash' => hash('sha256', $this->faker->uuid()),
            'slots' => [['principal_id' => 'approver-1', 'weight' => 1, 'ordinal' => 0]],
            'workspace_id' => fn (array $attributes): string => (string) Approval::on($this->connection)->findOrFail($attributes['approval_id'])->workspace_id,
        ];
    }

    public function forStage(ApprovalStage $stage): static
    {
        return $this->connection($stage->getConnectionName())->state([
            'approval_id' => $stage->approval_id,
            'stage_key' => $stage->stage_key,
            'workflow_version_id' => $stage->approval()->firstOrFail()->workflow_version_id,
        ]);
    }
}
