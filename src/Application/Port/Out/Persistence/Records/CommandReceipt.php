<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

class CommandReceipt
{
    public function __construct(
        public string $workspaceId,
        public string $commandKey,
        public string $requestFingerprint,
        public string $resultRequestId,
    ) {
        foreach ([
            $workspaceId,
            $commandKey,
            $requestFingerprint,
            $resultRequestId,
        ] as $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException(
                    'Command receipt fields required'
                );
            }
        }
    }
}
