<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\DTO\BusinessExecutionLease;
use Tetranyble\Approval\Application\DTO\BusinessExecutionStatus;

interface BusinessExecutionRepository
{
    /** Project REQUEST_AUTHORIZED outbox records without changing their publication status. */
    public function project(int $limit, DateTimeImmutable $now): int;

    /** @return list<BusinessExecutionLease> */
    public function claim(DateTimeImmutable $now, int $limit, int $leaseSeconds): array;

    public function succeed(BusinessExecutionLease $lease, DateTimeImmutable $now): void;

    public function fail(BusinessExecutionLease $lease, string $error, DateTimeImmutable $now, ?DateTimeImmutable $retryAt): void;

    public function status(string $workspaceId, string $requestId): ?BusinessExecutionStatus;
}
