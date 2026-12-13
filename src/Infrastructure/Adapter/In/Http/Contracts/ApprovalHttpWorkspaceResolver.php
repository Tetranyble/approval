<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/** Host determines the authoritative active workspace for this authenticated user. */
interface ApprovalHttpWorkspaceResolver
{
    public function resolve(Request $request, Authenticatable $actor): string;
}
