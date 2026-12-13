<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalExceptionReviewTask;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;

/** @extends Factory<ApprovalExceptionReviewTask> */
final class ApprovalExceptionReviewTaskFactory extends Factory
{
    protected $model = ApprovalExceptionReviewTask::class;

    public function definition(): array
    {
        return [
            'approval_id' => fn (array $attributes): int => ApprovalStage::factory()
                ->connection($this->connection)
                ->create(['stage_key' => $attributes['stage_key']])->approval_id,
            'stage_key' => 'REVIEW',
            'handler_key' => 'HUMAN_REVIEW',
            'rule_key' => 'RISK_RULE',
            'rule_version' => 1,
            'automation_reason' => 'RISK_REVIEW_REQUIRED',
            'facts_hash' => hash('sha256', $this->faker->uuid()),
            'status' => 'PENDING',
            'requested_at' => now()->subMinute(),
            'review_id' => null,
            'reviewer_id' => null,
            'decision' => null,
            'review_reason_code' => null,
            'reviewed_at' => null,
            'cancelled_at' => null,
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

    public function allowed(): static
    {
        return $this->resolved('ALLOW');
    }

    public function denied(): static
    {
        return $this->resolved('DENY');
    }

    private function resolved(string $decision): static
    {
        return $this->state([
            'status' => $decision,
            'review_id' => $this->faker->uuid(),
            'reviewer_id' => 'compliance-'.$this->faker->uuid(),
            'decision' => $decision,
            'review_reason_code' => 'RISK_REVIEWED',
            'reviewed_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state([
            'status' => 'CANCELLED',
            'cancelled_at' => now(),
        ]);
    }
}
