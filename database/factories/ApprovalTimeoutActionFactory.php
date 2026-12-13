<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalTimeoutAction;

/** @extends Factory<ApprovalTimeoutAction> */
final class ApprovalTimeoutActionFactory extends Factory
{
    protected $model = ApprovalTimeoutAction::class;

    public function definition(): array
    {
        return [
            'approval_id' => fn (array $attributes): int => ApprovalStage::factory()
                ->connection($this->connection)
                ->create(['stage_key' => $attributes['stage_key']])->approval_id,
            'workspace_id' => 'workspace-test',
            'stage_key' => 'REVIEW',
            'action_id' => 'remind_'.$this->faker->unique()->numberBetween(1000, 9999999),
            'action_type' => 'REMIND',
            'handler_key' => null,
            'due_at' => now()->addHour(),
            'status' => 'PENDING',
            'processed_at' => null,
        ];
    }

    public function forStage(ApprovalStage $stage): static
    {
        return $this->connection($stage->getConnectionName())->state([
            'approval_id' => $stage->approval_id,
            'workspace_id' => $stage->approval->workspace_id,
            'stage_key' => $stage->stage_key,
        ]);
    }

    public function escalate(string $handlerKey = 'NOTIFY_SUPERVISOR'): static
    {
        return $this->state(['action_type' => 'ESCALATE', 'handler_key' => $handlerKey]);
    }

    public function expired(): static
    {
        return $this->state(['action_type' => 'EXPIRE', 'handler_key' => null, 'status' => 'EXECUTED', 'due_at' => now()->subHour(), 'processed_at' => now()]);
    }
}
