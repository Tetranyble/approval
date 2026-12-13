<?php

namespace Tetranyble\Approval\Tests\Integration;

use Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver;

class WorkspaceResolutionFixture implements ApprovalWorkspaceResolver
{
    public string|int $workspace = '0042';

    public function resolve(): string|int
    {
        return $this->workspace;
    }
}
