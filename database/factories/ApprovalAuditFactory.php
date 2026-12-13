<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAudit;

/** @extends Factory<ApprovalAudit> */
class ApprovalAuditFactory extends Factory
{
    protected $model = ApprovalAudit::class;

    public function definition(): array
    {
        return [
            'approval_id' => Approval::factory()->connection($this->connection),
            'event_sequence' => 1,
            'event_type' => 'REQUEST_SUBMITTED',
            'occurred_at' => now(),
            'payload' => [],
            'workspace_id' => fn (array $attributes): string => (string) Approval::on($this->connection)->findOrFail($attributes['approval_id'])->workspace_id,
        ];
    }

    public function forApproval(Approval $approval): static
    {
        return $this->connection($approval->getConnectionName())->state(['approval_id' => $approval->getKey()]);
    }
}
