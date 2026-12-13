<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Domain\Rejection\VetoReview;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVetoReview;

/** @extends Factory<ApprovalVetoReview> */
class ApprovalVetoReviewFactory extends Factory
{
    protected $model = ApprovalVetoReview::class;

    public function definition(): array
    {
        return [
            'stage_key' => 'REVIEW',
            'approval_id' => fn (array $attributes): int => ApprovalStage::factory()->connection($this->connection)->create([
                'stage_key' => $attributes['stage_key'],
            ])->approval_id,
            'review_id' => $this->faker->uuid(),
            'reviewer_id' => 'reviewer-'.$this->faker->uuid(),
            'decision' => VetoReview::CLEARED->value,
            'reviewed_at' => now(),
            'reason_code' => null,
            'workspace_id' => fn (array $attributes): string => (string) Approval::on($this->connection)->findOrFail($attributes['approval_id'])->workspace_id,
        ];
    }

    public function forStage(ApprovalStage $stage): static
    {
        return $this->connection($stage->getConnectionName())->state([
            'approval_id' => $stage->approval_id,
            'stage_key' => $stage->stage_key,
        ]);
    }

    public function vetoed(): static
    {
        return $this->state(['decision' => VetoReview::VETOED->value]);
    }
}
