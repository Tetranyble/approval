<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalCommandReceipt;

/** @extends Factory<ApprovalCommandReceipt> */
class ApprovalCommandReceiptFactory extends Factory
{
    protected $model = ApprovalCommandReceipt::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'command_key' => $this->faker->uuid(),
            'request_fingerprint' => hash('sha256', $this->faker->uuid()),
            'result_request_id' => $this->faker->uuid(),
        ];
    }

    public function forApproval(Approval $approval): static
    {
        return $this->connection($approval->getConnectionName())->state([
            'workspace_id' => $approval->workspace_id,
            'result_request_id' => $approval->request_id,
        ]);
    }
}
