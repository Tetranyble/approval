<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\In\ApprovalActor;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpWorkspaceResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalWorkspaceContext;

/** Actor comes from Laravel authentication; workspace comes from a trusted host resolver. */
readonly class LaravelAuthenticatedApprovalPrincipalResolver implements ApprovalHttpPrincipalResolver
{
    public function __construct(private ?ApprovalHttpWorkspaceResolver $workspaces = null) {}

    public function resolve(Request $request): ApprovalHttpPrincipal
    {
        $user = $request->user() ?? auth()->user();
        if (! $user instanceof Authenticatable) {
            throw new AuthenticationException('Unauthenticated approval request');
        }

        $id = $user instanceof ApprovalActor ? $user->getApprovalActorId() : $user->getAuthIdentifier();
        if ((! is_string($id) && ! is_int($id)) || trim((string) $id) === '') {
            throw new AuthenticationException('Invalid authenticated approval actor');
        }

        $context = app(ApprovalWorkspaceContext::class);
        $workspaceId = $context->mode() === 'legacy'
            ? HostReference::workspace(($this->workspaces ?? app(ApprovalHttpWorkspaceResolver::class))->resolve($request, $user))
            : $context->resolve();

        return new ApprovalHttpPrincipal(
            workspaceId: $workspaceId,
            actorId: HostReference::normalize($id),
        );
    }
}
