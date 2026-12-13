<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\TimeoutOutboxLease;

interface TimeoutDeliveryOutbox
{
    /** @return list<TimeoutOutboxLease> */
    public function claim(DateTimeImmutable $now, int $limit, int $leaseSeconds): array;

    public function finish(TimeoutOutboxLease $lease, DateTimeImmutable $at, string $outcome): void;

    public function fail(TimeoutOutboxLease $lease, DateTimeImmutable $now, string $error, ?DateTimeImmutable $retryAt): void;

    public function stageIsActive(string $workspaceId, string $requestId, string $stageKey): bool;
}
