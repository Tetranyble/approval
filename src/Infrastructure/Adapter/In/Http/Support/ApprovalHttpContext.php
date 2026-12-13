<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Tetranyble\Approval\Application\Identity\PublicUuid;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalWorkspaceContext;

readonly class ApprovalHttpContext
{
    public function __construct(
        private ApprovalHttpPrincipalResolver $resolver,
        private ApprovalPublicIdRepository $publicIds,
    ) {}

    public function principal(Request $request): ApprovalHttpPrincipal
    {
        if ($request->user() === null && auth()->user() === null) {
            throw new AuthenticationException('Authentication is required');
        }

        // Host implementation must derive both IDs from its validated auth/session context.
        $principal = $this->resolver->resolve($request);
        app(ApprovalWorkspaceContext::class)->assertMatches($principal->workspaceId);

        return $principal;
    }

    public function internalRequestId(string $workspaceId, string $uuid): string
    {
        if (! PublicUuid::valid($uuid)) {
            abort(404);
        }

        return $this->publicIds->internalRequestId($workspaceId, $uuid) ?? abort(404);
    }

    public function publicRequestUuid(string $workspaceId, string $requestId): string
    {
        return $this->publicIds->publicRequestUuid($workspaceId, $requestId)
            ?? throw new \LogicException('Committed approval has no public ULID');
    }
}
