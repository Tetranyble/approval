<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\RevokeApprovalDelegation;
use Tetranyble\Approval\Application\Port\In\ApprovalDelegationAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\RevokeApprovalDelegationRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\DelegationAdminResponses;

class RevokeApprovalDelegationController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalDelegationAdministration $administration,
    ) {}

    public function __invoke(RevokeApprovalDelegationRequest $request, string $uuid): JsonResponse
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return DelegationAdminResponses::write(fn () => $this->administration->revoke(new RevokeApprovalDelegation(
            $principal->workspaceId, $principal->actorId, $uuid,
            $data['command_key'], $data['reason_code'],
        )));
    }
}
