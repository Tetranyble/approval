<?php

namespace Tetranyble\Approval\Application\Port\In;

interface ApprovalActor
{
    public function getApprovalActorId(): string|int;
}
