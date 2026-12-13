<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxRedrive;

/** @extends Factory<ApprovalOutboxRedrive> */
final class ApprovalOutboxRedriveFactory extends Factory
{
    protected $model = ApprovalOutboxRedrive::class;

    public function forOutbox(ApprovalOutboxMessage $message): static
    {
        return $this->connection($message->getConnectionName())->state([
            'workspace_id' => $message->workspace_id,
            'outbox_id' => $message->id,
        ]);
    }

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'outbox_id' => ApprovalOutboxMessage::factory(),
            'operator_id' => 'operator-test',
            'reason' => 'Operator-requested redrive',
            'previous_attempts' => 8,
            'created_at' => now(),
        ];
    }
}
