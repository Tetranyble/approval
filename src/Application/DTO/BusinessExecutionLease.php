<?php

namespace Tetranyble\Approval\Application\DTO;

readonly class BusinessExecutionLease
{
    public function __construct(
        public int $rowId,
        public string $token,
        public int $attempt,
        public ApprovedBusinessAction $action,
    ) {}
}
