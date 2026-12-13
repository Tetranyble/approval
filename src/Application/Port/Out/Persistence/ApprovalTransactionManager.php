<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

interface ApprovalTransactionManager
{
    /**
     * Execute the callback in one database transaction.
     *
     * Request, assignment, audit, command receipt
     * and outbox adapters must share that transaction.
     *
     * On failure, roll back every mutation.
     *
     * @template T
     *
     * @param  Closure():T  $work
     * @return T
     */
    public function transaction(\Closure $work): mixed;
}
