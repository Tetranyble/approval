<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalGrant;

/** @extends Factory<ApprovalGrant> */
class ApprovalGrantFactory extends Factory
{
    protected $model = ApprovalGrant::class;

    public function definition(): array
    {
        return [
            'grant_id' => $this->faker->uuid(),
            'source' => DelegationMode::EXPLICIT->value,
            'workspace_id' => 'workspace-test',
            'scope_key' => 'branch:test',
            'workflow_key' => 'LOAN',
            'stage_key' => null,
            'principal_id' => 'approver-1',
            'delegate_id' => 'delegate-1',
            'authorized_by' => 'admin-1',
            'valid_from' => now()->subHour(),
            'valid_until' => now()->addDay(),
            'revoked_at' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(['valid_from' => now()->subDays(2), 'valid_until' => now()->subDay()]);
    }

    public function revoked(): static
    {
        return $this->state(['revoked_at' => now()->subMinute()]);
    }

    public function authorizedSubstitute(): static
    {
        return $this->state(['source' => DelegationMode::AUTHORIZED_SUBSTITUTE->value]);
    }
}
