<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalVote;

/** @extends Factory<ApprovalVote> */
class ApprovalVoteFactory extends Factory
{
    protected $model = ApprovalVote::class;

    public function definition(): array
    {
        return [
            'stage_key' => 'REVIEW',
            'approval_id' => fn (array $attributes): int => ApprovalStage::factory()->connection($this->connection)->create([
                'stage_key' => $attributes['stage_key'],
            ])->approval_id,
            'decision_id' => $this->faker->uuid(),
            'principal_id' => 'approver-1',
            'actor_id' => fn (array $attributes): string => $attributes['principal_id'],
            'vote' => Vote::APPROVE->value,
            'decided_at' => now(),
            'delegation_evidence_id' => null,
            'delegation_mode' => null,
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

    public function rejected(): static
    {
        return $this->state(['vote' => Vote::REJECT->value]);
    }

    public function abstained(): static
    {
        return $this->state(['vote' => Vote::ABSTAIN->value]);
    }
}
