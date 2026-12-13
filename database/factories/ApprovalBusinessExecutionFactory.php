<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalBusinessExecution;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;

/** @extends Factory<ApprovalBusinessExecution> */
final class ApprovalBusinessExecutionFactory extends Factory
{
    protected $model = ApprovalBusinessExecution::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'request_id' => fn (array $attributes): string => Approval::factory()
                ->connection($this->connection)->authorized()
                ->create(['workspace_id' => $attributes['workspace_id']])->request_id,
            'outbox_message_id' => fn (array $attributes): int => ApprovalOutboxMessage::factory()
                ->connection($this->connection)->create([
                    'workspace_id' => $attributes['workspace_id'],
                    'aggregate_id' => $attributes['request_id'],
                    'event_type' => 'REQUEST_AUTHORIZED',
                ])->getKey(),
            'idempotency_key' => 'approval:business:'.hash('sha256', $this->faker->uuid()),
            'status' => 'PENDING',
            'attempts' => 0,
            'available_at' => now(),
        ];
    }

    public function forAuthorizedApproval(Approval $approval, ApprovalOutboxMessage $event): static
    {
        if ($approval->workspace_id !== $event->workspace_id ||
            $approval->request_id !== $event->aggregate_id ||
            $event->event_type !== 'REQUEST_AUTHORIZED') {
            throw new \InvalidArgumentException('Execution factory requires the matching authorization event');
        }

        return $this->connection($approval->getConnectionName())->state([
            'workspace_id' => $approval->workspace_id,
            'request_id' => $approval->request_id,
            'outbox_message_id' => $event->getKey(),
        ]);
    }
}
