<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;

/** @extends Factory<ApprovalOutboxMessage> */
class ApprovalOutboxMessageFactory extends Factory
{
    protected $model = ApprovalOutboxMessage::class;

    public function definition(): array
    {
        return [
            'message_id' => $this->faker->uuid(),
            'workspace_id' => 'workspace-test',
            'aggregate_id' => $this->faker->uuid(),
            'event_type' => 'REQUEST_SUBMITTED',
            'idempotency_key' => $this->faker->uuid(),
            'payload' => [],
            'occurred_at' => now()->subMinute(),
            'published_at' => null,
            'attempts' => 0,
            'last_error' => null,
        ];
    }

    public function forApproval(Approval $approval): static
    {
        return $this->connection($approval->getConnectionName())->state([
            'workspace_id' => $approval->workspace_id,
            'aggregate_id' => $approval->request_id,
        ]);
    }

    public function published(): static
    {
        return $this->state(['published_at' => now(), 'attempts' => 1, 'last_error' => null]);
    }

    public function failed(): static
    {
        return $this->state(['published_at' => null, 'attempts' => 1, 'last_error' => 'Fixture delivery failure']);
    }
}
