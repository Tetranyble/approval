<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

class ApprovalSlot
{
    public function __construct(
        public string $principalId,
        public int $weight,
        public int $ordinal,
    ) {
        if (
            trim($principalId) === '' ||
            $weight < 1 ||
            $ordinal < 0
        ) {
            throw new \InvalidArgumentException(
                'Invalid approval slot'
            );
        }
    }
}
