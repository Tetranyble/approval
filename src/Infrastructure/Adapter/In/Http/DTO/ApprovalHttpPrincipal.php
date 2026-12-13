<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO;

use InvalidArgumentException;

readonly class ApprovalHttpPrincipal
{
    public function __construct(
        public string $workspaceId,
        public string $actorId,
    ) {
        if (trim($workspaceId) === '' || trim($actorId) === '') {
            throw new InvalidArgumentException('Authenticated workspace and actor are required');
        }
    }
}
