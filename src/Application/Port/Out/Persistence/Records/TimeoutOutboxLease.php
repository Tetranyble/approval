<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use Tetranyble\Approval\Application\DTO\TimeoutDelivery;

readonly class TimeoutOutboxLease
{
    public function __construct(
        public int $outboxRowId,
        public string $leaseToken,
        public int $attempt,
        public TimeoutDelivery $delivery,
    ) {}
}
