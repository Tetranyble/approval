<?php

namespace Tetranyble\Approval\Application\Port\Out;

interface ApprovalIdGenerator
{
    public function nextRequestId(): string;

    public function nextDecisionId(): string;
}
