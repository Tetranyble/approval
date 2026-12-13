<?php

namespace Tetranyble\Approval\Application\DTO;

use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;

class ApprovalOperationResult
{
    public function __construct(
        public string $requestId,
        public ApprovalRequestStatus $status,
        public bool $replayed = false,
        public bool $decisionRecorded = false,
        public ?string $reasonCode = null,
    ) {}
}
