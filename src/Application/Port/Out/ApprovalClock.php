<?php

namespace Tetranyble\Approval\Application\Port\Out;

use DateTimeImmutable;

interface ApprovalClock
{
    public function now(): DateTimeImmutable;
}
