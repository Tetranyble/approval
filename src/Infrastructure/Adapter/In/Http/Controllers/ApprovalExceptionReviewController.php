<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\RecordApprovalExceptionReview;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\RecordExceptionReviewRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpResponses;

class ApprovalExceptionReviewController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalApplication $application,
    ) {}

    public function __invoke(RecordExceptionReviewRequest $request, string $uuid): JsonResponse
    {
        $actor = $this->context->principal($request);
        $data = $request->validated();

        return ApprovalHttpResponses::command(fn () => $this->application->recordExceptionReview(new RecordApprovalExceptionReview(
            workspaceId: $actor->workspaceId,
            requestId: $this->context->internalRequestId($actor->workspaceId, $uuid),
            stageKey: $data['stage_key'],
            actorId: $actor->actorId,
            decision: ExceptionReviewDecision::from($data['decision']),
            reasonCode: $data['reason_code'],
            commandKey: $data['command_key'],
        )), $this->context, $actor->workspaceId);
    }
}
