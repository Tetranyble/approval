<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;

class ApplicationTestClock implements ApprovalClock
{
    public function __construct(public DateTimeImmutable $current) {}

    public function now(): DateTimeImmutable
    {
        return $this->current;
    }
}
