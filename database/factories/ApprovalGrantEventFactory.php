<?php

namespace Tetranyble\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalGrantEvent;

/** @extends Factory<ApprovalGrantEvent> */
final class ApprovalGrantEventFactory extends Factory
{
    protected $model = ApprovalGrantEvent::class;

    public function definition(): array
    {
        return [
            'workspace_id' => 'workspace-test',
            'grant_uuid' => (string) str()->ulid(),
            'event_type' => 'GRANTED',
            'actor_id' => 'admin-1',
            'reason_code' => 'ADMIN_REQUEST',
            'command_key' => 'grant:'.$this->faker->uuid(),
            'fingerprint' => hash('sha256', $this->faker->uuid()),
            'occurred_at' => now(),
        ];
    }
}
