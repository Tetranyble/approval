<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalDelegationLock;

/** @extends Factory<ApprovalDelegationLock> */
final class ApprovalDelegationLockFactory extends Factory
{
    protected $model = ApprovalDelegationLock::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'scope_hash' => hash('sha256', $this->faker->uuid()),
        ];
    }
}
