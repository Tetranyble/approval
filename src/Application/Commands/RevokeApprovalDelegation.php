<?php

namespace Tetranyble\Approval\Application\Commands;

use InvalidArgumentException;
use Tetranyble\Approval\Application\Identity\PublicUuid;

readonly class RevokeApprovalDelegation
{
    public function __construct(
        public string $workspaceId,
        public string $actorId,
        public string $grantUuid,
        public string $commandKey,
        public string $reasonCode,
    ) {
        PublicUuid::validate($grantUuid);
        if (trim($workspaceId) === '' || trim($actorId) === '' || trim($commandKey) === '') {
            throw new InvalidArgumentException('Revocation identity is required');
        }
        if (strlen($commandKey) > 128 || ! preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reasonCode)) {
            throw new InvalidArgumentException('Invalid revocation command');
        }
    }
}
