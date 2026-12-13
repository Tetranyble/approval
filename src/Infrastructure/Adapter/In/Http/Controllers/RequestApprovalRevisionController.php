<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\RequestApprovalRevision;
use Tetranyble\Approval\Application\Port\In\ApprovalRevisionApplication;
use Tetranyble\Approval\Domain\Request\RevisionDisposition;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\RequestApprovalRevisionRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpResponses;

class RequestApprovalRevisionController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalRevisionApplication $application,
    ) {}

    public function __invoke(RequestApprovalRevisionRequest $request, string $uuid): JsonResponse
    {
        $actor = $this->context->principal($request);
        $data = $request->validated();

        return ApprovalHttpResponses::command(fn () => $this->application->requestRevision(new RequestApprovalRevision(
            workspaceId: $actor->workspaceId,
            requestId: $this->context->internalRequestId($actor->workspaceId, $uuid),
            stageKey: $data['stage_key'],
            actorId: $actor->actorId,
            disposition: RevisionDisposition::from($data['disposition']),
            comment: $data['comment'],
            commandKey: $data['command_key'],
        )), $this->context, $actor->workspaceId);
    }
}
