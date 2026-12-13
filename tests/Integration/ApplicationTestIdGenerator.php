<?php

namespace Tetranyble\Approval\Tests\Integration;

use Tetranyble\Approval\Application\Port\Out\ApprovalIdGenerator;

class ApplicationTestIdGenerator implements ApprovalIdGenerator
{
    private int $requests = 0;

    private int $decisions = 0;

    public function nextRequestId(): string
    {
        return 'request-'.++$this->requests;
    }

    public function nextDecisionId(): string
    {
        return 'decision-'.++$this->decisions;
    }
}
