<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace;

use LogicException;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver;

class ConfiguredWorkspaceResolver implements ApprovalWorkspaceResolver
{
    public function resolve(): string
    {
        $id = config('approval.workspace.id');
        try {
            return HostReference::workspace($id);
        } catch (\InvalidArgumentException $exception) {
            throw new LogicException('A valid approval.workspace.id is required in single workspace mode', 0, $exception);
        }
    }
}
