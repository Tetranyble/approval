<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\GeneralOutboxLease;

/** Owns non-timeout publication claims. Timeout delivery has its own repository. */
interface GeneralOutboxDeliveryRepository
{
    /** @return list<GeneralOutboxLease> */
    public function claim(DateTimeImmutable $now, int $limit, int $leaseSeconds): array;

    /** Conditional acknowledgement: throws if another worker owns the lease. */
    public function acknowledge(GeneralOutboxLease $lease, DateTimeImmutable $at): void;

    /** A null retryAt moves the message to dead-letter state. */
    public function fail(
        GeneralOutboxLease $lease,
        DateTimeImmutable $at,
        string $reason,
        ?DateTimeImmutable $retryAt,
    ): void;

    /**
     * Administrator-only redrive; workspace and public ULID are mandatory.
     * Returns false for nonexistent, already published, or non-dead messages.
     */
    public function redrive(
        string $workspaceId,
        string $eventUuid,
        string $operatorId,
        string $reason,
        DateTimeImmutable $at,
    ): bool;

    /** @return array{pending:int,in_flight:int,delayed:int,dead:int,published:int} */
    public function stats(DateTimeImmutable $now, ?string $workspaceId = null): array;
}
