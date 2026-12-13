<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\RetireWorkflowVersionRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\WorkflowAdminResponses;

class RetireWorkflowVersionController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalWorkflowAdministration $administration,
    ) {}

    public function __invoke(RetireWorkflowVersionRequest $request, string $uuid): JsonResponse
    {
        $principal = $this->context->principal($request);

        return WorkflowAdminResponses::write(fn () => $this->administration->retireVersion(
            $principal->workspaceId, $principal->actorId, $uuid,
            (string) $request->validated('reason_code'),
        ));
    }
}
