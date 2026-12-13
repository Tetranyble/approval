<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions;

use Closure;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;

class LaravelApprovalTransactionManager implements ApprovalTransactionManager
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function transaction(Closure $work): mixed
    {
        // Laravel retries only deadlocks. Retrying from this transaction boundary
        // rolls back the entire command before it can expose a transient database
        // deadlock to a caller; command receipts preserve idempotent replay.
        return $this->db->connection()->transaction($work, attempts: 3);
    }
}
