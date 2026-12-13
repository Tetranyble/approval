<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Clock;

use DateTimeImmutable;
use DateTimeZone;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;

class SystemApprovalClock implements ApprovalClock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
