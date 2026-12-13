<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\ListWorkflowVersionsRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\WorkflowVersionResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class WorkflowVersionController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalWorkflowAdministration $administration,
    ) {}

    public function index(ListWorkflowVersionsRequest $request): AnonymousResourceCollection
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return WorkflowVersionResource::collection($this->administration->versions(
            $principal->workspaceId, $principal->actorId,
            $data['workflow_key'] ?? null, (int) ($data['limit'] ?? 50),
        ));
    }

    public function show(Request $request, string $uuid): WorkflowVersionResource
    {
        $principal = $this->context->principal($request);
        $record = $this->administration->findVersion($principal->workspaceId, $principal->actorId, $uuid);
        abort_if($record === null, 404);

        return new WorkflowVersionResource($record);
    }
}
