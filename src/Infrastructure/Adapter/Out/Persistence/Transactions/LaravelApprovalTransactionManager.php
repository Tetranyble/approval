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
        // Do not automatically re-run an application command on deadlock.
        // Caller may deliberately retry the entire idempotent command.
        return $this->db->connection()->transaction($work, attempts: 1);
    }
}
