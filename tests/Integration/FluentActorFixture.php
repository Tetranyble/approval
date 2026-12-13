<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Auth\GenericUser;
use Tetranyble\Approval\Application\Port\In\ApprovalActor;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovalActions;

class FluentActorFixture extends GenericUser implements ApprovalActor
{
    use HasApprovalActions;

    public function getApprovalActorId(): string|int
    {
        return $this->getAuthIdentifier();
    }
}
