<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

readonly class DueTimeoutAction
{
    public function __construct(
        public int $rowId,
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $actionId,
    ) {}
}
