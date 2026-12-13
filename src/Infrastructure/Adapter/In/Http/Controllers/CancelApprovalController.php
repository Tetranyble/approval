<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\CancelApproval;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\CancelApprovalRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpResponses;

class CancelApprovalController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalApplication $application,
    ) {}

    public function __invoke(CancelApprovalRequest $request, string $uuid): JsonResponse
    {
        $actor = $this->context->principal($request);
        $data = $request->validated();

        return ApprovalHttpResponses::command(fn () => $this->application->cancel(new CancelApproval(
            workspaceId: $actor->workspaceId,
            requestId: $this->context->internalRequestId($actor->workspaceId, $uuid),
            actorId: $actor->actorId,
            reasonCode: $data['reason_code'],
            commandKey: $data['command_key'],
        )), $this->context, $actor->workspaceId);
    }
}
