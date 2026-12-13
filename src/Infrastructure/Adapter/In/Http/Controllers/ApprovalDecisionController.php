<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\CastDecisionRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpResponses;

class ApprovalDecisionController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalApplication $application,
    ) {}

    public function __invoke(CastDecisionRequest $request, string $uuid): JsonResponse
    {
        $actor = $this->context->principal($request);
        $data = $request->validated();

        return ApprovalHttpResponses::command(fn () => $this->application->castDecision(new CastApprovalDecision(
            workspaceId: $actor->workspaceId,
            requestId: $this->context->internalRequestId($actor->workspaceId, $uuid),
            stageKey: $data['stage_key'],
            principalId: $data['principal_id'],
            actorId: $actor->actorId,
            vote: Vote::from($data['vote']),
            commandKey: $data['command_key'],
            reasonCode: $data['reason_code'] ?? null,
        )), $this->context, $actor->workspaceId);
    }
}
