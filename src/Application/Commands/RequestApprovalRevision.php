<?php

namespace Tetranyble\Approval\Application\Commands;

use InvalidArgumentException;
use Tetranyble\Approval\Domain\Request\RevisionDisposition;

class RequestApprovalRevision
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $actorId,
        public RevisionDisposition $disposition,
        public string $comment,
        public string $commandKey,
    ) {
        foreach ([$workspaceId, $requestId, $stageKey, $actorId, $comment, $commandKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Revision command contains an empty field');
            }
        }
        if (strlen($comment) > 2000) {
            throw new InvalidArgumentException('Revision comment exceeds 2000 bytes');
        }
    }
}
