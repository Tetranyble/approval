<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use Tetranyble\Approval\Application\Port\Out\Persistence\Records\OutboxMessage;

interface ApprovalOutbox
{
    /**
     * Insert atomically with approval state changes.
     * Idempotency key must be unique.
     */
    public function append(OutboxMessage $message): void;
}
