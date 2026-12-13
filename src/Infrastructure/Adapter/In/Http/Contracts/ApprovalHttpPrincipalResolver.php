<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts;

use Illuminate\Http\Request;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;

/** Host-resolved authenticated actor and workspace. Never read these from HTTP input. */
interface ApprovalHttpPrincipalResolver
{
    public function resolve(Request $request): ApprovalHttpPrincipal;
}
