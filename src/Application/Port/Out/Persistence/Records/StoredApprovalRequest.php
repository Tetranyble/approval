<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use InvalidArgumentException;
use Tetranyble\Approval\Domain\Request\ApprovalRequestSnapshot;

class StoredApprovalRequest
{
    public function __construct(
        public ApprovalRequestSnapshot $snapshot,
        public int $storageVersion,
    ) {
        if ($storageVersion < 1) {
            throw new InvalidArgumentException(
                'Storage version must be positive'
            );
        }
    }
}
