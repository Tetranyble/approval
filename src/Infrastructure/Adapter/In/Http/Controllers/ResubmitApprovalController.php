<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\ResubmitApproval;
use Tetranyble\Approval\Application\Port\In\ApprovalRevisionApplication;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\ResubmitApprovalRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpResponses;

class ResubmitApprovalController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalRevisionApplication $application,
    ) {}

    public function __invoke(ResubmitApprovalRequest $request, string $uuid): JsonResponse
    {
        $actor = $this->context->principal($request);
        $data = $request->validated();

        return ApprovalHttpResponses::command(fn () => $this->application->resubmit(new ResubmitApproval(
            workspaceId: $actor->workspaceId,
            requestId: $this->context->internalRequestId($actor->workspaceId, $uuid),
            actorId: $actor->actorId,
            commandKey: $data['command_key'],
        )), $this->context, $actor->workspaceId, 201);
    }
}
