<?php

namespace Tetranyble\Approval\Application\Port\Out;

/** Resolve the validated workspace for the current operation, never an untrusted input. */
interface ApprovalWorkspaceResolver
{
    public function resolve(): string|int;
}
