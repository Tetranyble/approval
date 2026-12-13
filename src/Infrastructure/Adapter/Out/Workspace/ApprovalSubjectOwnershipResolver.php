<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace;

use Illuminate\Database\Eloquent\Model;

/** Host verifies persisted ownership for custom relations or tenant-bound connections. */
interface ApprovalSubjectOwnershipResolver
{
    public function resolve(Model $subject): string|int;
}
