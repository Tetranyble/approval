<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\PublishWorkflowDraftRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\WorkflowAdminResponses;

class PublishWorkflowDraftController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalWorkflowAdministration $administration,
    ) {}

    public function __invoke(PublishWorkflowDraftRequest $request, string $uuid): JsonResponse
    {
        $principal = $this->context->principal($request);

        return WorkflowAdminResponses::write(fn () => $this->administration->publishDraft(
            $principal->workspaceId, $principal->actorId, $uuid,
            (int) $request->validated('expected_revision'),
        ), 201);
    }
}
