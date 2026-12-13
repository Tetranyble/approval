<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpWorkspaceResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;

/** Actor comes from Laravel authentication; workspace comes from a trusted host resolver. */
readonly class LaravelAuthenticatedApprovalPrincipalResolver implements ApprovalHttpPrincipalResolver
{
    public function __construct(private ApprovalHttpWorkspaceResolver $workspaces) {}

    public function resolve(Request $request): ApprovalHttpPrincipal
    {
        $user = $request->user();
        if (! $user instanceof Authenticatable) {
            throw new AuthenticationException('Unauthenticated approval request');
        }

        $id = $user->getAuthIdentifier();
        if ((! is_string($id) && ! is_int($id)) || trim((string) $id) === '') {
            throw new AuthenticationException('Invalid authenticated approval actor');
        }

        return new ApprovalHttpPrincipal(
            workspaceId: $this->workspaces->resolve($request, $user),
            actorId: (string) $id,
        );
    }
}
