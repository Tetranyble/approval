<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use Tetranyble\Approval\Application\Port\Out\Persistence\Records\CommandReceipt;

interface ApprovalCommandReceiptRepository
{
    public function find(
        string $workspaceId,
        string $commandKey
    ): ?CommandReceipt;

    /**
     * Unique: workspace_id + command_key.
     * Never overwrite a conflicting receipt.
     */
    public function insert(
        CommandReceipt $receipt
    ): void;
}
