<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\CreateWorkflowDraftRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\ListWorkflowVersionsRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\UpdateWorkflowDraftRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\WorkflowDraftResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\WorkflowAdminResponses;

class WorkflowDraftController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalWorkflowAdministration $administration,
    ) {}

    public function index(ListWorkflowVersionsRequest $request): AnonymousResourceCollection
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return WorkflowDraftResource::collection($this->administration->drafts(
            $principal->workspaceId, $principal->actorId,
            $data['workflow_key'] ?? null, (int) ($data['limit'] ?? 50),
        ));
    }

    public function store(CreateWorkflowDraftRequest $request): JsonResponse
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return WorkflowAdminResponses::write(fn () => $this->administration->createDraft(
            $principal->workspaceId, $principal->actorId, $data['workflow_key'],
            $data['version_id'], $data['stages'],
        ), 201);
    }

    public function show(Request $request, string $uuid): WorkflowDraftResource
    {
        $principal = $this->context->principal($request);
        $record = $this->administration->findDraft($principal->workspaceId, $principal->actorId, $uuid);
        abort_if($record === null, 404);

        return new WorkflowDraftResource($record);
    }

    public function update(UpdateWorkflowDraftRequest $request, string $uuid): JsonResponse
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return WorkflowAdminResponses::write(fn () => $this->administration->updateDraft(
            $principal->workspaceId, $principal->actorId, $uuid,
            (int) $data['expected_revision'], $data['stages'],
        ));
    }
}
