<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\RecordApprovalVeto;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Domain\Rejection\VetoReview;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\RecordVetoReviewRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpResponses;

class ApprovalVetoReviewController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalApplication $application,
    ) {}

    public function __invoke(RecordVetoReviewRequest $request, string $uuid): JsonResponse
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return ApprovalHttpResponses::command(fn () => $this->application->recordVetoReview(
            new RecordApprovalVeto(
                workspaceId: $principal->workspaceId,
                requestId: $this->context->internalRequestId($principal->workspaceId, $uuid),
                stageKey: $data['stage_key'],
                actorId: $principal->actorId,
                decision: VetoReview::from($data['decision']),
                commandKey: $data['command_key'],
                reasonCode: $data['reason_code'] ?? null,
            ),
        ), $this->context, $principal->workspaceId);
    }
}
