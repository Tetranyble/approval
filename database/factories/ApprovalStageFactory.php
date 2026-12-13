<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;

/** @extends Factory<ApprovalStage> */
class ApprovalStageFactory extends Factory
{
    protected $model = ApprovalStage::class;

    public function definition(): array
    {
        return [
            'approval_id' => Approval::factory()->connection($this->connection),
            'stage_key' => 'REVIEW',
            'status' => StageState::ACTIVE->value,
            'activated_at' => now()->subMinute(),
            'expiry_at' => null,
            'workspace_id' => fn (array $attributes): string => (string) Approval::on($this->connection)->findOrFail($attributes['approval_id'])->workspace_id,
        ];
    }

    public function forApproval(Approval $approval): static
    {
        return $this->connection($approval->getConnectionName())->state(['approval_id' => $approval->getKey()]);
    }

    public function waiting(): static
    {
        return $this->state([
            'status' => StageState::WAITING->value,
            'activated_at' => null,
            'expiry_at' => null,
        ]);
    }

    public function approved(): static
    {
        return $this->state(['status' => StageState::APPROVED->value]);
    }
}
